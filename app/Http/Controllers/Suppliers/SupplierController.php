<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = Supplier::query();
        // Default to active if no status is provided
        $status = $request->query('status', 'active');
        // Only apply filter if the value is valid
        if (in_array($status, ['active', 'inactive', 'archived'])) {
            $query->where('status', $status);
        }

        // Eager load account relationship
        $suppliers = $query->with('account')->orderBy('id')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());

        // Map suppliers to include account details safely
        $data = $suppliers->getCollection()->map(function ($supplier) {
            return [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'status' => $supplier->status,
                'email' => $supplier->email ?? null,
                'phone' => $supplier->phone,
                'whatsapp_contact' => $supplier->whatsapp_contact ?? null,
                'company_name' => $supplier->company_name ?? null,
                'address' => $supplier->address ?? null,
                'account' => $supplier->account ? [
                    'supplier_account_id' => $supplier->account->id,
                    'balance' => $supplier->account->balance,
                    'created_at' => $supplier->account->created_at->format('Y-m-d H:i:s'),
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Suppliers fetched successfully',
            'data' => $data,
            'pagination' => $this->pagination($suppliers),
            'errors' => null,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'status' => 'sometimes|nullable|string|in:active,inactive,archived',
            'email' => 'nullable|email|unique:suppliers,email',
            'phone' => 'nullable|string|max:20|unique:suppliers,phone',
            'whatsapp_contact' => 'nullable|string|max:20',
            'company_name' => 'nullable|string|max:255',
            'address' => 'nullable|string',
        ]);

        $supplier = Supplier::create($request->all());

        return response()->json([
            'success' => true,
            'message' => 'Supplier created successfully',
            'data' => $supplier,
            'errors' => null,
        ]);
    }

    public function show(Supplier $supplier)
    {
        // Load purchases and account
        $supplier->load(['purchases', 'account']);

        // Format the response
        $data = [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'status' => $supplier->status,
            'balance' => $supplier->account->balance ?? "0",
            'purchases' => $supplier->purchases->map(function ($purchase) {
                return [
                    'id' => $purchase->id,
                    'invoice_number' => $purchase->invoice_no,
                    'total_amount' => $purchase->total_amount,
                    'due_amount' => $purchase->due_amount,
                    'status' => $purchase->status,
                    'payment_status' => $purchase->payment_status,
                    'date' => $purchase->created_at->format('Y-m-d'),
                ];
            }),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Supplier details fetched successfully',
            'data' => $data,
            'errors' => null,
        ]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'status' => 'sometimes|nullable|string|in:active,inactive,archived',
            'email' => 'sometimes|nullable|email|unique:suppliers,email,'.$supplier->id,
            'phone' => 'sometimes|nullable|string|max:20|unique:suppliers,phone,'.$supplier->id,
            'whatsapp_contact' => 'sometimes|nullable|string|max:20',
            'company_name' => 'sometimes|nullable|string|max:255',
            'address' => 'sometimes|nullable|string',
        ]);
        $supplier->update($request->all());

        return response()->json([
            'success' => true,
            'message' => 'Supplier updated successfully',
            'data' => $supplier,
            'errors' => null,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:active,inactive,archived',
        ]);
        $supplier = Supplier::findOrFail($id);
        $supplier->status = $validated['status'];
        $supplier->save();

        return response()->json([
            'success' => true,
            'message' => 'Supplier status updated successfully',
            'data' => $supplier,
            'errors' => null,
        ]);
    }

    public function destroy(Supplier $supplier)
    {
        $supplier->delete();

        return response()->json([
            'success' => true,
            'message' => 'Supplier deleted successfully',
            'data' => null,
            'errors' => null,
        ]);
    }

    public function restore($id)
    {
        Supplier::withTrashed()->findOrFail($id)->restore();
        return response()->json([
            'success' => true,
            'message' => 'Supplier restored successfully',
        ]);
    }

    public function forceDelete($id)
    {
        Supplier::withTrashed()->findOrFail($id)->forceDelete();
        return response()->json([
            'success' => true,
            'message' => 'Supplier permanently deleted',
        ]);
    }
}
