<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $type = $request->query('type');

        $query = Tag::orderBy('name');
        if ($type) {
            $query->where('type', $type);
        }

        $tags = $query->get(['id', 'name', 'type', 'created_at', 'updated_at']);

        return response()->json([
            'success' => true,
            'message' => 'Tags fetched successfully',
            'data' => $tags
        ], Response::HTTP_OK);
    }

    /**
     * Display only colors (legacy endpoint).
     */
    public function indexColors()
    {
        $colors = Tag::where('type', 'color')
            ->orderBy('name')
            ->get(['id', 'name', 'created_at', 'updated_at']);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue colors fetched successfully',
            'data' => $colors
        ], Response::HTTP_OK);
    }

    /**
     * Display only shapes (legacy endpoint).
     */
    public function indexShapes()
    {
        $shapes = Tag::where('type', 'shape')
            ->orderBy('name')
            ->get(['id', 'name', 'created_at', 'updated_at']);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shapes fetched successfully',
            'data' => $shapes
        ], Response::HTTP_OK);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('tags')->where(function ($query) use ($request) {
                    return $query->where('type', $request->input('type'));
                })
            ],
            'type' => 'required|string|in:color,shape',
        ]);

        $tag = Tag::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tag created successfully',
            'data' => $tag
        ], Response::HTTP_CREATED);
    }

    /**
     * Store a color tag (legacy endpoint).
     */
    public function storeColor(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('tags')->where(function ($query) {
                    return $query->where('type', 'color');
                })
            ],
        ]);

        $color = Tag::create([
            'name' => $validated['name'],
            'type' => 'color',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue color created successfully',
            'data' => $color
        ], Response::HTTP_CREATED);
    }

    /**
     * Store a shape tag (legacy endpoint).
     */
    public function storeShape(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('tags')->where(function ($query) {
                    return $query->where('type', 'shape');
                })
            ],
        ]);

        $shape = Tag::create([
            'name' => $validated['name'],
            'type' => 'shape',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Catalogue shape created successfully',
            'data' => $shape
        ], Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $tag = Tag::find($id);

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'Tag not found'
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'success' => true,
            'message' => 'Tag fetched successfully',
            'data' => $tag
        ], Response::HTTP_OK);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $tag = Tag::find($id);

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'Tag not found'
            ], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('tags')->where(function ($query) use ($tag) {
                    return $query->where('type', $tag->type);
                })->ignore($tag->id)
            ],
        ]);

        $tag->update([
            'name' => $validated['name'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tag updated successfully',
            'data' => $tag
        ], Response::HTTP_OK);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $tag = Tag::find($id);

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'Tag not found'
            ], Response::HTTP_NOT_FOUND);
        }

        if ($tag->products()->exists() || $tag->articles()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Tag is currently in use and cannot be deleted'
            ], Response::HTTP_CONFLICT);
        }

        $tag->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tag deleted successfully'
        ], Response::HTTP_OK);
    }
}
