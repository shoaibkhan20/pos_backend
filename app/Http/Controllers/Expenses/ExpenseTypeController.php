<?php

namespace App\Http\Controllers\Expenses;
use App\Http\Controllers\Controller;
use App\Models\ExpenseType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ExpenseTypeController extends Controller
{
    /**
     * Display a listing of all expense types.
     */
    public function index()
    {
        $types = ExpenseType::select('id', 'name')->get();

        return response()->json([
            'success' => true,
            'message' => 'Expense types fetched successfully.',
            'data' => $types,
        ]);
    }

    /**
     * Store a newly created expense type.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:expense_types,name',
            'description' => 'nullable|string',
        ]);

        $type = ExpenseType::create([
            'name' => $request->name,
            'description' => $request->description,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Expense type created successfully.',
            'data' => $type,
        ], 201);
    }

    /**
     * Display the specified expense type.
     */
    public function show($id)
    {
        $type = ExpenseType::select('id', 'name', 'description')->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Expense type details fetched successfully.',
            'data' => $type,
        ]);
    }

    /**
     * Update the specified expense type.
     */
    public function update(Request $request, $id)
    {
        $type = ExpenseType::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:expense_types,name,'.$type->id,
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $type->update($request->only(['name', 'description']));

        return response()->json([
            'success' => true,
            'message' => 'Expense type updated successfully.',
            'data' => $type,
        ]);
    }

    /**
     * Remove the specified expense type.
     */
    public function destroy($id)
    {
        $type = ExpenseType::findOrFail($id);
        $type->delete();

        return response()->json([
            'success' => true,
            'message' => 'Expense type deleted successfully.',
        ]);
    }
}
