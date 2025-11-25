<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SalePayment;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $invoices = Invoice::query()
            ->select([
                'invoices.id',
                'invoices.invoice_number',
                'invoices.sale_id',
            ])
            ->addSelect([
                'total_paid' => SalePayment::selectRaw('COALESCE(SUM(amount),0)')
                    ->whereColumn('sale_id', 'invoices.sale_id'),
            ])
            ->with([
                'sale:id,customer_id,total_amount,grand_total,sale_date', // Added sale_date
                'sale.customer:id,name,customer_type_id',
                'sale.customer.type:id,name',
            ])
            ->orderByDesc('invoices.id')
            ->paginate(20);

        // Transform payload into a DTO
        $data = $invoices->map(function ($inv) {
            $sale = $inv->sale;
            $grand = $sale->grand_total ?? 0;
            $paid = $inv->total_paid ?? 0;

            return [
                'invoice_number' => $inv->invoice_number,
                'sale_date' => $sale->sale_date ?? null, // Include sale date
                'customer_name' => $sale->customer->name ?? 'Walk-in',
                'customer_type' => $sale->customer->type->name ?? '-',
                'total_amount' => $grand,
                'total_paid' => $paid,
                'balance' => $grand - $paid,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Invoices fetched successfully',
            'data' => $data,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
