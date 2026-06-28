<?php

namespace App\Http\Controllers\Books;

use App\Http\Controllers\Controller;
use App\Models\CatalogueBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CatalogueBooksController extends Controller
{
    /**
     * GET /api/catalogue-books
     * List all books with live stock summary.
     */
    public function index(Request $request)
    {
        // ✅ Default limit = 10, Max limit = 100 (safety guard)
        $limit = (int) $request->query('limit', 10);
        $limit = $limit > 0 ? $limit : 10;
        $limit = min($limit, 100);

        // Get filter parameters
        $searchQuery = $request->query('search');

        $query = CatalogueBook::with(['category', 'subCategory'])->withCount([
            'issues as total_issues_count',
            'activeIssues as active_issues_count',
        ]);

        // =============================
        // Apply General Search Filter
        // =============================
        if ($searchQuery) {
            $query->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('description', 'like', "%{$searchQuery}%")
                    ->orWhere('price_code', 'like', "%{$searchQuery}%")
                    ->orWhere('company_name', 'like', "%{$searchQuery}%")
                    ->orWhere('location', 'like', "%{$searchQuery}%");
            });
        }

        // Exact matches / filters
        if ($request->has('catalogue_book_category_id')) {
            $query->where('catalogue_book_category_id', $request->query('catalogue_book_category_id'));
        }
        if ($request->has('catalogue_book_sub_category_id')) {
            $query->where('catalogue_book_sub_category_id', $request->query('catalogue_book_sub_category_id'));
        }
        if ($request->has('purchase_price')) {
            $query->where('purchase_price', $request->query('purchase_price'));
        }
        if ($request->has('sale_price')) {
            $query->where('sale_price', $request->query('sale_price'));
        }
        if ($request->has('date')) {
            $query->whereDate('date', $request->query('date'));
        }

        $paginator = $query->latest()->paginate($limit);

        $books = $paginator->getCollection()->map(fn($book) => $this->format($book));

        return response()->json([
            'success' => true,
            'message' => 'Books fetched successfully',
            'data' => $books,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
                'next_page' => $paginator->hasMorePages()
                    ? $paginator->currentPage() + 1
                    : null,
            ],
            'applied_filters' => $request->all(),
            'error' => null,
        ]);
    }

    /**
     * POST /api/catalogue-books
     * Add a new book to the catalogue.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:2048',
            'date' => 'required|date',
            'quantity' => 'required|integer|min:1',
            'purchase_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'price_code' => 'nullable|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'catalogue_book_category_id' => 'nullable|exists:catalogue_book_categories,id',
            'catalogue_book_sub_category_id' => 'nullable|exists:catalogue_book_categories,id',
            'location' => 'nullable|string|max:255',
            'last_modified_date' => 'nullable|date',
        ]);

        // Handle optional picture upload
        if ($request->hasFile('image')) {
            $data['picture'] = $request->file('image')
                ->store('catalogue-books', 'public');
        }

        // Start with all copies available
        $data['available_quantity'] = $data['quantity'];
        $data['status'] = 'available';

        $book = CatalogueBook::create($data);
        $book->syncStatus();
        return response()->json([
            'success' => true,
            'message' => 'Book added to catalogue successfully',
            'data' => $this->format($book->load(['category', 'subCategory'])),
            'error' => null,
        ], 201);
    }

    /**
     * GET /api/catalogue-books/{id}
     * Single book with its full issue history.
     */
    public function show($id)
    {
        $book = CatalogueBook::with([
            'category',
            'subCategory',
            'activeIssues' => fn($q) => $q->orderByDesc('issue_date'),
        ])->find($id);

        if (!$book) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'message' => 'Book fetched successfully',
            'data' => [
                ...$this->format($book),
                'issues' => $book->activeIssues->map(fn($issue) => $this->formatIssue($issue)),
            ],
            'error' => null,
        ]);
    }

    /**
     * PATCH /api/catalogue-books/{id}
     * Update book details. Changing quantity recalculates status.
     */
    public function update(Request $request, $id)
    {
        $book = CatalogueBook::find($id);
        if (!$book) {
            return $this->notFound();
        }
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'picture' => 'nullable|image|max:2048',
            'date' => 'sometimes|required|date',
            'quantity' => 'sometimes|required|integer|min:1',
            'purchase_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'price_code' => 'nullable|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'catalogue_book_category_id' => 'nullable|exists:catalogue_book_categories,id',
            'catalogue_book_sub_category_id' => 'nullable|exists:catalogue_book_categories,id',
            'location' => 'nullable|string|max:255',
            'last_modified_date' => 'nullable|date',
        ]);
        // Replace old picture if a new one is uploaded
        if ($request->hasFile('picture')) {
            if ($book->picture) {
                Storage::disk('public')->delete($book->picture);
            }
            $data['picture'] = $request->file('picture')
                ->store('catalogue-books', 'public');
        }

        $book->update($data);

        // If total quantity changed, recalculate available_quantity and status
        if (isset($data['quantity'])) {
            $book->syncStatus();
        }

        return response()->json([
            'success' => true,
            'message' => 'Book updated successfully',
            'data' => $this->format($book->fresh(['category', 'subCategory'])),
            'error' => null,
        ]);
    }

    /**
     * DELETE /api/catalogue-books/{id}
     * Only allowed when there are no active (issued) copies.
     */
    public function destroy($id)
    {
        $book = CatalogueBook::find($id);

        if (!$book) {
            return $this->notFound();
        }

        if ($book->activeIssues()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this book because it has copies currently issued to customers.',
                'data' => null,
                'error' => ['book' => ['Book has active issues.']],
            ], 409);
        }

        // Clean up picture from storage
        if ($book->picture) {
            Storage::disk('public')->delete($book->picture);
        }

        $book->delete();

        return response()->json([
            'success' => true,
            'message' => 'Book deleted successfully',
            'data' => null,
            'error' => null,
        ]);
    }

    /*
    |------------------------------------------------------------------
    | Private helpers
    |------------------------------------------------------------------
    */

    private function format(CatalogueBook $book): array
    {
        return [
            'id' => $book->id,
            'name' => $book->name,
            'description' => $book->description,
            'picture' => $book->picture
                ? asset('storage/' . $book->picture)
                : null,
            'date' => $book->date?->toDateString(),
            'quantity' => $book->quantity,
            'available_quantity' => $book->available_quantity,
            'status' => $book->status,
            'active_issues_count' => $book->active_issues_count ?? null,
            'created_at' => $book->created_at,
            'purchase_price' => $book->purchase_price ? (float) $book->purchase_price : null,
            'sale_price' => $book->sale_price ? (float) $book->sale_price : null,
            'price_code' => $book->price_code,
            'company_name' => $book->company_name,
            'location' => $book->location,
            'last_modified_date' => $book->last_modified_date?->toDateTimeString(),
            'catalogue_book_category_id' => $book->catalogue_book_category_id,
            'catalogue_book_sub_category_id' => $book->catalogue_book_sub_category_id,
            'category' => $book->category ? ['id' => $book->category->id, 'name' => $book->category->name] : null,
            'sub_category' => $book->subCategory ? ['id' => $book->subCategory->id, 'name' => $book->subCategory->name] : null,
        ];
    }

    private function formatIssue($issue): array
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
            'quantity' => $issue->quantity,
            'status' => $issue->status,
            'is_overdue' => $issue->isOverdue(),
            'notes' => $issue->notes,
        ];
    }

    private function notFound()
    {
        return response()->json([
            'success' => false,
            'message' => 'Book not found',
            'data' => null,
            'error' => [],
        ], 404);
    }
}
