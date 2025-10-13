<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use Illuminate\Http\Request;

class CustomerTypeController extends Controller
{
    /**
     * Display all customer types.
     */
    public function index()
    {
        $types = CustomerType::all();

        return response()->json([
            'success' => true,
            'message' => 'Customer types fetched successfully',
            'data'    => $types,
            'error'   => null,
        ]);
    }

    public function dropdown()
    {
        $types = CustomerType::pluck('name');

        return response()->json([
            'success' => true,
            'message' => 'Customer types fetched successfully',
            'data'    => $types,
            'error'   => null,
        ]);
    }

    /**
     * Store a newly created customer type.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255|unique:customer_types,name',
            'description'   => 'nullable|string',
            'discount_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $type = CustomerType::create($request->only('name', 'description', 'discount_rate'));

        return response()->json([
            'success' => true,
            'message' => 'Customer type created successfully',
            'data'    => $type,
            'error'   => null,
        ], 201);
    }

    /**
     * Display a specific customer type.
     */
    public function show($id)
    {
        $type = CustomerType::find($id);

        if (!$type) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found',
                'data'    => null,
                'error'   => [],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Customer type fetched successfully',
            'data'    => $type,
            'error'   => null,
        ]);
    }

    /**
     * Update a customer type.
     */
    public function update(Request $request, $id)
    {
        $type = CustomerType::find($id);

        if (!$type) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found',
                'data'    => null,
                'error'   => [],
            ], 404);
        }

        $request->validate([
            'name'          => 'sometimes|required|string|max:255|unique:customer_types,name,' . $type->id,
            'description'   => 'nullable|string',
            'discount_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $type->update($request->only('name', 'description', 'discount_rate'));

        return response()->json([
            'success' => true,
            'message' => 'Customer type updated successfully',
            'data'    => $type,
            'error'   => null,
        ]);
    }

    /**
     * Remove a customer type.
     */
    public function destroy($id)
    {
        $type = CustomerType::find($id);

        if (!$type) {
            return response()->json([
                'success' => false,
                'message' => 'Customer type not found',
                'data'    => null,
                'error'   => [],
            ], 404);
        }

        $type->delete();

        return response()->json([
            'success' => true,
            'message' => 'Customer type deleted successfully',
            'data'    => null,
            'error'   => null,
        ]);
    }
}
