<?php

namespace App\Http\Controllers\Expenses;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $paginator = Expense::with('type:id,name')
            ->orderByDesc('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize(), ['id', 'name', 'expense_type_id', 'description', 'total_amount', 'date', 'status']);
        $expenses = $paginator->getCollection()->map(function ($expense) {
                return [
                    'id' => $expense->id,
                    'name' => $expense->name,
                    'description' => $expense->description,
                    'total_amount' => $expense->total_amount,
                    'date' => $expense->date,
                    'status' => $expense->status,
                    'type' => $expense->type ? $expense->type->name : null,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Expenses fetched successfully.',
            'data' => $expenses,
            'pagination' => $this->pagination($paginator),
            'errors' => null,
        ]);
    }

    /**
     * Store a newly created expense with optional attachments.
     */
    public function store(Request $request)
    {
        // ✅ Validate request directly
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'expense_type' => 'required|string|max:255', // now string instead of ID
            'description' => 'nullable|string',
            'total_amount' => 'required|numeric|min:0',
            'date' => 'required|date',
            'status' => 'required',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf,docx,xlsx|max:2048', // optional multiple files
        ]);

        // 🧩 Create or fetch existing expense type
        $type = ExpenseType::firstOrCreate(
            ['name' => ucfirst(strtolower($validated['expense_type']))]
        );

        // ✅ Create Expense using validated data
        $expense = Expense::create([
            'name' => $validated['name'],
            'expense_type_id' => $type->id,
            'description' => $validated['description'] ?? null,
            'total_amount' => $validated['total_amount'],
            'date' => $validated['date'],
            'status' => $validated['status'],
        ]);

        // 📎 Handle Attachments (if any)
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('expenses', 'public');
                $fullUrl = asset('storage/'.$path);

                ExpenseAttachment::create([
                    'expense_id' => $expense->id,
                    'file_path' => $fullUrl,
                    'file_name' => $file->getClientOriginalName(),
                ]);
            }
        }

        // ✅ Load relationships for clean response
        $expense->load(['type', 'attachments']);

        return response()->json([
            'success' => true,
            'message' => 'Expense added successfully.',
            'data' => $expense,
            'errors' => null,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $expense = Expense::with([
            'type:id,name',
            'attachments:id,expense_id,file_path',
        ])->findOrFail($id, [
            'id',
            'name',
            'description',
            'total_amount',
            'date',
            'status',
        ]);

        // Transform response: show only type name
        $data = [
            'id' => $expense->id,
            'name' => $expense->name,
            'description' => $expense->description,
            'total_amount' => $expense->total_amount,
            'date' => $expense->date,
            'status' => $expense->status,
            'type' => $expense->type ? $expense->type->name : null,
            'attachments' => $expense->attachments->map(function ($file) {
                return [
                    'file_path' => $file->file_path,
                ];
            }),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Expense details fetched successfully.',
            'data' => $data,
        ]);
    }

    /**
     * Update an existing expense record and its attachments.
     */
    public function update(Request $request, $id)
    {
        $expense = Expense::findOrFail($id);
        // ✅ Validate request directly
        $validated = $request->validate([
            'name' => 'sometimes|nullable|string|max:255',
            'expense_type' => 'sometimes|nullable',
            'description' => 'sometimes|nullable|string',
            'total_amount' => 'sometimes|nullable|numeric|min:0',
            'date' => 'sometimes|nullable|date',
            'status' => 'sometimes|nullable',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf,docx,xlsx|max:2048',
        ]);

        $type = null;
        if (!empty($validated['expense_type'])) {
            $type = ExpenseType::firstOrCreate(
                ['name' => ucfirst(strtolower($validated['expense_type']))]
            );
        }

        $expense->update([
            'name' => $validated['name'] ?? $expense->name,
            'expense_type_id' => $type->id ?? $expense->expense_type_id,
            'description' => $validated['description'] ?? $expense->description,
            'total_amount' => $validated['total_amount'] ?? $expense->total_amount,
            'date' => $validated['date'] ?? $expense->date,
            'status' => $validated['status'] ?? $expense->status,
        ]);

        // 📎 If new attachments are uploaded, add them (don’t delete old ones)
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('expenses', 'public');
                $fullUrl = asset('storage/'.$path);
                ExpenseAttachment::create([
                    'expense_id' => $expense->id,
                    'file_path' => $fullUrl,
                    'file_name' => $file->getClientOriginalName(),
                ]);
            }
        }

        // ✅ Load relationships for clean response
        $expense->load(['type', 'attachments']);

        return response()->json([
            'success' => true,
            'message' => 'Expense updated successfully.',
            'data' => $expense,
        ]);
    }

    /**
     * Remove the specified expense and its attachments.
     */
    public function destroy($id)
    {
        $expense = Expense::with('attachments')->findOrFail($id);

        // Delete physical files
        foreach ($expense->attachments as $attachment) {
            if (Storage::disk('public')->exists($attachment->file_path)) {
                Storage::disk('public')->delete($attachment->file_path);
            }
        }

        // Delete expense and attachments from DB
        $expense->delete();

        return response()->json([
            'success' => true,
            'message' => 'Expense deleted successfully.',
        ]);
    }
}
