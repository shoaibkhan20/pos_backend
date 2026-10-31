<?php

namespace App\Http\Controllers\Books;

use App\Http\Controllers\Controller;
use App\Models\BookIssue;
use App\Models\BookIssueItem;
use App\Models\CatalogueBook;
use Illuminate\Http\Request;

class BookIssuesController extends Controller
{
    /**
     * GET /api/book-issues
     * List issues, optionally filtered by status or book_id.
     *
     * Query params:
     *   ?status=issued|returned|lost|partial
     *   ?book_id=1
     *   ?overdue=true   (only overdue active issues)
     */
    public function index(Request $request)
    {
        $query = BookIssue::with('items.catalogueBook:id,name')
            ->orderByDesc('issue_date');

        if ($request->filled('book_id')) {
            $query->whereHas('items', fn($q) => $q->where('catalogue_book_id', $request->book_id));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        $paginator = $query->orderByDesc('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());
        $issues = $paginator->getCollection()->map(fn($i) => $this->format($i));

        return response()->json([
            'success' => true,
            'message' => 'Book issues fetched successfully',
            'data' => $issues,
            'pagination' => $this->pagination($paginator),
            'error' => null,
        ]);
    }

    /**
     * POST /api/book-issues
     * Issue (lend) copies of one or more books to a customer.
     * Creates one parent BookIssue with multiple BookIssueItem children.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'issue_date' => 'required|date',
            'expected_return_date' => 'nullable|date|after_or_equal:issue_date',
            'security_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'books' => 'required|array|min:1',
            'books.*.catalogue_book_id' => 'required|exists:catalogue_books,id',
            'books.*.quantity' => 'required|integer|min:1',
        ]);

        // Combine repeated book rows and validate against live active issues,
        // rather than relying on a potentially stale stored stock value.
        $requestedQuantities = collect($data['books'])
            ->groupBy('catalogue_book_id')
            ->map(fn($entries) => $entries->sum('quantity'));

        foreach ($requestedQuantities as $bookId => $requestedQuantity) {
            $book = CatalogueBook::findOrFail($bookId);
            $availableQuantity = $book->computedAvailableQuantity();

            if ($requestedQuantity > $availableQuantity) {
                return response()->json([
                    'success' => false,
                    'message' => "Not enough copies available for \"{$book->name}\". Only {$availableQuantity} copy/copies in stock.",
                    'data' => null,
                    'error' => ['quantity' => ["Requested quantity exceeds available stock for book: {$book->name}."]],
                ], 422);
            }
        }

        // Create the parent issue
        $issue = BookIssue::create([
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'] ?? null,
            'issue_date' => $data['issue_date'],
            'expected_return_date' => $data['expected_return_date'] ?? null,
            'security_amount' => $data['security_amount'] ?? 0,
            'notes' => $data['notes'] ?? null,
            'status' => 'issued',
        ]);

        // Auto-generate tracking number
        $issue->tracking_number = now()->year . '-' . str_pad($issue->id, 6, '0', STR_PAD_LEFT);
        $issue->saveQuietly();

        // Create child items
        foreach ($data['books'] as $bookEntry) {
            BookIssueItem::create([
                'book_issue_id' => $issue->id,
                'catalogue_book_id' => $bookEntry['catalogue_book_id'],
                'quantity' => $bookEntry['quantity'],
                'status' => 'issued',
            ]);

            // Sync each book's available stock
            CatalogueBook::find($bookEntry['catalogue_book_id'])->syncStatus();
        }

        return response()->json([
            'success' => true,
            'message' => 'Books issued successfully',
            'data' => $this->format($issue->load('items.catalogueBook:id,name')),
            'error' => null,
        ], 201);
    }

    /**
     * GET /api/book-issues/{id}
     * Single issue detail with all its items.
     */
    public function show($id)
    {
        $issue = BookIssue::with('items.catalogueBook:id,name,quantity,available_quantity,status')
            ->find($id);

        if (!$issue) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'message' => 'Issue fetched successfully',
            'data' => $this->format($issue),
            'error' => null,
        ]);
    }

    /**
     * POST /api/book-issues/search
     * Look up an issue by its tracking number.
     */
    public function findByTracking(Request $request)
    {
        $request->validate([
            'tracking_number' => 'required|string',
        ]);

        $issue = BookIssue::with('items.catalogueBook:id,name,quantity,available_quantity,status')
            ->where('tracking_number', $request->tracking_number)
            ->first();

        if (!$issue) {
            return response()->json([
                'success' => false,
                'message' => 'No issue found with that tracking number.',
                'data' => null,
                'error' => ['tracking' => ['Tracking number not found.']],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Issue found',
            'data' => $this->format($issue),
            'error' => null,
        ]);
    }

    /**
     * PATCH /api/book-issue-items/{itemId}/return
     * Return a specific book from an issue.
     */
    public function returnItem(Request $request, $itemId)
    {
        $item = BookIssueItem::with(['catalogueBook', 'bookIssue'])->find($itemId);

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Book issue item not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        if (!$item->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This item is already closed (returned or lost).',
                'data' => null,
                'error' => ['status' => ['Item is not in an active state.']],
            ], 422);
        }

        $data = $request->validate([
            'actual_return_date' => 'nullable|date',
        ]);

        $item->update([
            'status' => 'returned',
            'actual_return_date' => $data['actual_return_date'] ?? now()->toDateString(),
        ]);

        // Restore copies to the book's stock
        $item->catalogueBook->syncStatus();

        // Sync the parent issue status
        $item->bookIssue->syncStatus();

        return response()->json([
            'success' => true,
            'message' => 'Book returned successfully. Stock has been updated.',
            'data' => $this->format($item->bookIssue->fresh('items.catalogueBook:id,name')),
            'error' => null,
        ]);
    }

    /**
     * PATCH /api/book-issue-items/{itemId}/lost
     * Mark a specific book from an issue as lost.
     */
    public function markItemLost(Request $request, $itemId)
    {
        $item = BookIssueItem::with(['catalogueBook', 'bookIssue'])->find($itemId);

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Book issue item not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        if (!$item->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This item is already closed (returned or lost).',
                'data' => null,
                'error' => ['status' => ['Item is not in an active state.']],
            ], 422);
        }

        $item->update([
            'status' => 'lost',
        ]);

        // Reduce total quantity permanently, then recalculate
        $book = $item->catalogueBook;
        $book->quantity = max(0, $book->quantity - $item->quantity);
        $book->saveQuietly();
        $book->syncStatus();

        // Sync the parent issue status
        $item->bookIssue->syncStatus();

        return response()->json([
            'success' => true,
            'message' => 'Item marked as lost. Book stock has been adjusted.',
            'data' => $this->format($item->bookIssue->fresh('items.catalogueBook:id,name')),
            'error' => null,
        ]);
    }

    /*
    |------------------------------------------------------------------
    | Private helpers
    |------------------------------------------------------------------
    */

    private function format(BookIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'tracking_number' => $issue->tracking_number,
            'customer_name' => $issue->customer_name,
            'customer_phone' => $issue->customer_phone,
            'issue_date' => $issue->issue_date?->toDateString(),
            'expected_return_date' => $issue->expected_return_date?->toDateString(),
            'actual_return_date' => $issue->actual_return_date?->toDateString(),
            'security_amount' => $issue->security_amount,
            'status' => $issue->status,
            'notes' => $issue->notes,
            'items' => $issue->items->map(fn($item) => [
                'id' => $item->id,
                'book_id' => $item->catalogue_book_id,
                'book_name' => $item->catalogueBook?->name,
                'quantity' => $item->quantity,
                'status' => $item->status,
                'actual_return_date' => $item->actual_return_date?->toDateString(),
            ])->values()->all(),
        ];
    }

    private function notFound()
    {
        return response()->json([
            'success' => false,
            'message' => 'Book issue record not found',
            'data' => null,
            'error' => [],
        ], 404);
    }
}
