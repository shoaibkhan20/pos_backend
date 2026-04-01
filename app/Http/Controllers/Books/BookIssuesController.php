<?php

namespace App\Http\Controllers\Books;

use App\Http\Controllers\Controller;
use App\Models\BookIssue;
use App\Models\CatalogueBook;
use Illuminate\Http\Request;

class BookIssuesController extends Controller
{
    /**
     * GET /api/book-issues
     * List issues, optionally filtered by status or book_id.
     *
     * Query params:
     *   ?status=issued|returned|lost
     *   ?book_id=1
     *   ?overdue=true   (only overdue active issues)
     */
    public function index(Request $request)
    {
        $query = BookIssue::with('catalogueBook:id,name')
            ->orderByDesc('issue_date');

        if ($request->filled('book_id')) {
            $query->where('catalogue_book_id', $request->book_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->boolean('overdue')) {
            $query->overdue(); // uses scopeOverdue() on the model
        }

        $issues = $query->get()->map(fn($i) => $this->format($i));

        return response()->json([
            'success' => true,
            'message' => 'Book issues fetched successfully',
            'data' => $issues,
            'error' => null,
        ]);
    }

    /**
     * POST /api/book-issues
     * Issue (lend) copies of a book to a customer.
     * Guards that enough copies are available before proceeding.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'catalogue_book_id' => 'required|exists:catalogue_books,id',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'issue_date' => 'required|date',
            'expected_return_date' => 'nullable|date|after_or_equal:issue_date',
            'security_amount' => 'nullable|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $book = CatalogueBook::find($data['catalogue_book_id']);

        // 🛑 Stock guard — cannot issue more than what's physically available
        if ($data['quantity'] > $book->available_quantity) {
            return response()->json([
                'success' => false,
                'message' => "Not enough copies available. Only {$book->available_quantity} copy/copies in stock.",
                'data' => null,
                'error' => ['quantity' => ['Requested quantity exceeds available stock.']],
            ], 422);
        }

        $data['status'] = 'issued';

        $issue = BookIssue::create($data);

        // Auto-generate a unique, human-readable tracking number
        // Format: 4-digit-year-{6-digit-zero-padded-id}  e.g. 2026-000001
        $issue->tracking_number = now()->year . '-' . str_pad($issue->id, 6, '0', STR_PAD_LEFT);
        $issue->saveQuietly();

        // Recalculate book's available_quantity and status
        $book->syncStatus();

        return response()->json([
            'success' => true,
            'message' => 'Book issued successfully',
            'data' => $this->format($issue->load('catalogueBook:id,name')),
            'error' => null,
        ], 201);
    }

    /**
     * GET /api/book-issues/{id}
     * Single issue detail.
     */
    public function show($id)
    {
        $issue = BookIssue::with('catalogueBook:id,name,quantity,available_quantity,status')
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
     * GET /api/book-issues/search?tracking=BK-2026-000001
     *
     * Look up an active issue by its tracking number.
     * Returns full issue details including security_amount so the
     * manager can verify before processing a return.
     */
    public function findByTracking(Request $request)
    {
        $request->validate([
            'tracking_number' => 'required|string',
        ]);

        $issue = BookIssue::with('catalogueBook:id,name,quantity,available_quantity,status')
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
     * PATCH /api/book-issues/{id}/return
     * Mark the issue as returned. Sets actual_return_date.
     * Restores the copies back to the book's available stock.
     */
    public function returnBook(Request $request, $id)
    {
        $issue = BookIssue::with('catalogueBook')->find($id);

        if (!$issue) {
            return $this->notFound();
        }

        if (!$issue->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This issue is already closed (returned or lost).',
                'data' => null,
                'error' => ['status' => ['Issue is not in an active state.']],
            ], 422);
        }

        $data = $request->validate([
            'actual_return_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $issue->update([
            'status' => 'returned',
            'actual_return_date' => $data['actual_return_date'] ?? now()->toDateString(),
            'notes' => $data['notes'] ?? $issue->notes,
        ]);

        // Restore copies to the book's stock
        $issue->catalogueBook->syncStatus();

        return response()->json([
            'success' => true,
            'message' => 'Book returned successfully. Stock has been updated.',
            'data' => $this->format($issue->fresh('catalogueBook:id,name')),
            'error' => null,
        ]);
    }

    /**
     * PATCH /api/book-issues/{id}/lost
     * Mark the issue as lost.
     * The copies are NOT restored to stock (they are genuinely gone).
     * The book's status is recalculated (the lost qty stays "out").
     */
    public function markLost(Request $request, $id)
    {
        $issue = BookIssue::with('catalogueBook')->find($id);
        if (!$issue) {
            return $this->notFound();
        }
        if (!$issue->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This issue is already closed (returned or lost).',
                'data' => null,
                'error' => ['status' => ['Issue is not in an active state.']],
            ], 422);
        }

        $data = $request->validate([
            'notes' => 'nullable|string',
        ]);
        $issue->update([
            'status' => 'lost',
            'notes' => $data['notes'] ?? $issue->notes,
        ]);
        // Reduce total quantity permanently to reflect the lost copy/copies,
        // then recalculate status.
        $book = $issue->catalogueBook;
        $book->quantity = max(0, $book->quantity - $issue->quantity);
        $book->saveQuietly(); // save new total first
        $book->syncStatus();  // then recalculate available_quantity and status

        return response()->json([
            'success' => true,
            'message' => 'Issue marked as lost. Book stock has been adjusted.',
            'data' => $this->format($issue->fresh('catalogueBook:id,name')),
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
            'book_id' => $issue->catalogueBook->id ?? null,
            'book_name' => $issue->catalogueBook->name ?? null,
            'customer_name' => $issue->customer_name,
            'customer_phone' => $issue->customer_phone,
            'issue_date' => $issue->issue_date?->toDateString(),
            'expected_return_date' => $issue->expected_return_date?->toDateString(),
            'actual_return_date' => $issue->actual_return_date?->toDateString(),
            'security_amount' => $issue->security_amount,
            'quantity' => $issue->quantity,
            'status' => $issue->status,
            'notes' => $issue->notes,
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
