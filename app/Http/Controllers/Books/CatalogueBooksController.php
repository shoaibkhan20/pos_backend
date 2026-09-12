<?php

namespace App\Http\Controllers\Books;

use App\Http\Controllers\Controller;
use App\Models\CatalogueBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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

        $query = CatalogueBook::with(['category', 'subCategory', 'colors:id,name', 'shapes:id,name'])->withCount([
            'issues as total_issues_count',
            'activeIssues as active_issues_count',
        ])->withSum('activeIssues as active_issued_quantity', 'quantity');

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
            'picture' => 'nullable|image|max:2048',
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
            'color_ids' => 'nullable|array',
            'color_ids.*' => [Rule::exists('tags', 'id')->where('type', 'color')],
            'shape_ids' => 'nullable|array',
            'shape_ids.*' => [Rule::exists('tags', 'id')->where('type', 'shape')],
        ]);

        $colorIds = $data['color_ids'] ?? [];
        $shapeIds = $data['shape_ids'] ?? [];
        unset($data['color_ids'], $data['shape_ids']);

        // Handle optional picture upload
        $uploadedImage = $request->file('image') ?? $request->file('picture');
        if ($uploadedImage) {
            $data['picture'] = $uploadedImage->store('catalogue-books', 'public');
        }

        unset($data['image']);

        // Start with all copies available
        $data['available_quantity'] = $data['quantity'];
        $data['status'] = 'available';

        $book = CatalogueBook::create($data);
        $book->tags()->sync(array_values(array_unique([...$colorIds, ...$shapeIds])));
        $book->syncStatus();
        return response()->json([
            'success' => true,
            'message' => 'Book added to catalogue successfully',
            'data' => $this->format($book->load(['category', 'subCategory', 'colors:id,name', 'shapes:id,name'])),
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
            'colors:id,name',
            'shapes:id,name',
            'activeIssues' => fn($q) => $q->with('bookIssue')->orderByDesc('created_at'),
        ])->find($id);

        if (!$book) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'message' => 'Book fetched successfully',
            'data' => [
                ...$this->format($book),
                'active_issues' => $book->activeIssues->map(fn($item) => $this->formatIssue($item))->values(),
                // Kept for existing frontend clients.
                'issues' => $book->activeIssues->map(fn($item) => $this->formatIssue($item))->values(),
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
            'image' => 'nullable|image|max:2048',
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
            'color_ids' => 'sometimes|nullable|array',
            'color_ids.*' => [Rule::exists('tags', 'id')->where('type', 'color')],
            'shape_ids' => 'sometimes|nullable|array',
            'shape_ids.*' => [Rule::exists('tags', 'id')->where('type', 'shape')],
        ]);
        $updateColors = array_key_exists('color_ids', $data);
        $updateShapes = array_key_exists('shape_ids', $data);
        $colorIds = $data['color_ids'] ?? [];
        $shapeIds = $data['shape_ids'] ?? [];
        unset($data['color_ids'], $data['shape_ids']);

        if (isset($data['quantity']) && $data['quantity'] < $book->issuedQuantity()) {
            return response()->json([
                'success' => false,
                'message' => 'Quantity cannot be lower than the number of copies currently issued.',
                'data' => null,
                'error' => ['quantity' => ['Return or close active issues before reducing the quantity.']],
            ], 422);
        }

        // Replace old picture if a new one is uploaded
        $uploadedImage = $request->file('image') ?? $request->file('picture');
        if ($uploadedImage) {
            if ($book->picture) {
                Storage::disk('public')->delete($book->picture);
            }
            $data['picture'] = $uploadedImage->store('catalogue-books', 'public');
        }

        unset($data['image']);

        $book->update($data);

        if ($updateColors || $updateShapes) {
            $tagIds = [
                ...($updateColors ? $colorIds : $book->colors()->pluck('tags.id')->all()),
                ...($updateShapes ? $shapeIds : $book->shapes()->pluck('tags.id')->all()),
            ];
            $book->tags()->sync(array_values(array_unique($tagIds)));
        }

        // If total quantity changed, recalculate available_quantity and status
        if (isset($data['quantity'])) {
            $book->syncStatus();
        }

        return response()->json([
            'success' => true,
            'message' => 'Book updated successfully',
            'data' => $this->format($book->fresh(['category', 'subCategory', 'colors:id,name', 'shapes:id,name'])),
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
        $issuedQuantity = (int) ($book->active_issued_quantity ?? $book->issuedQuantity());
        $availableQuantity = max(0, $book->quantity - $issuedQuantity);
        $status = match (true) {
            $availableQuantity <= 0 => 'unavailable',
            $availableQuantity < $book->quantity => 'partially_issued',
            default => 'available',
        };
        $imageUrl = $book->picture
            ? request()->getSchemeAndHttpHost() . '/storage/' . ltrim($book->picture, '/')
            : null;
        $activeIssuesCount = $book->active_issues_count
            ?? ($book->relationLoaded('activeIssues') ? $book->activeIssues->count() : null);

        return [
            'id' => $book->id,
            'name' => $book->name,
            'description' => $book->description,
            'picture' => $imageUrl,
            'image' => $imageUrl,
            'image_url' => $imageUrl,
            'date' => $book->date?->toDateString(),
            'quantity' => $book->quantity,
            'available_quantity' => $availableQuantity,
            'issued_quantity' => $issuedQuantity,
            'status' => $status,
            'can_be_issued' => $availableQuantity > 0,
            'active_issues_count' => $activeIssuesCount,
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
            'colors' => $book->relationLoaded('colors')
                ? $book->colors->map(fn($tag) => ['id' => $tag->id, 'name' => $tag->name])->values()
                : [],
            'shapes' => $book->relationLoaded('shapes')
                ? $book->shapes->map(fn($tag) => ['id' => $tag->id, 'name' => $tag->name])->values()
                : [],
        ];
    }

    private function formatIssue($item): array
    {
        $issue = $item->bookIssue;

        return [
            'id' => $issue?->id,
            'issue_item_id' => $item->id,
            'tracking_number' => $issue?->tracking_number,
            'customer' => [
                'name' => $issue?->customer_name,
                'phone' => $issue?->customer_phone,
            ],
            'issue_date' => $issue?->issue_date?->toDateString(),
            'expected_return_date' => $issue?->expected_return_date?->toDateString(),
            'quantity' => $item->quantity,
            'status' => $item->status,
            'is_overdue' => $item->isOverdue(),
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
