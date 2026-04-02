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
                'sale.items'
            ])
            ->orderByDesc('invoices.id')
            ->get();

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
                'balance' => max($grand - $paid, 0),
                'products' => $sale->items->map(function ($item) {
                    return $item->displayName();
                }),
                'items_count' => $sale->items->count(),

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
    public function show(string $invoiceNumber)
    {
        $invoice = Invoice::query()
            ->with([
                'sale:id,customer_id,total_amount,grand_total,sale_date',
                'sale.customer:id,name,customer_type_id',
                'sale.customer.type:id,name',
                'sale.payments:id,sale_id,amount,payment_method,payment_date',
                'sale.items',
            ])
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if (!$invoice) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice not found',
                'data' => null,
            ], 404);
        }

        $sale = $invoice->sale;

        $totalPaid = $sale->payments->sum('amount');
        $grandTotal = $sale->grand_total ?? 0;

        $customerName = $sale->customer?->name ?? 'Walk-in';
        $customerType = $sale->customer?->type?->name ?? 'walk-in';

        return response()->json([
            'success' => true,
            'message' => 'Invoice fetched successfully',
            'data' => [
                'invoice_number' => $invoice->invoice_number,
                'sale_date' => $sale->sale_date,

                'customer' => [
                    'name' => $customerName,
                    'type' => $customerType, // ✅ never null
                ],

                'items' => $sale->items->map(function ($item) {
                    return [
                        'name' => $item->displayName(),
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'tax_rate' => $item->tax_rate,
                        'tax_amount' => $item->tax_amount,
                        'total_price' => $item->total_price,
                    ];
                }),

                'summary' => [
                    'total_amount' => $sale->total_amount,
                    'grand_total' => $grandTotal,
                    'total_paid' => $totalPaid,
                    'balance' => $grandTotal - $totalPaid,
                ],

                'payments' => $sale->payments->map(fn($p) => [
                    'amount' => $p->amount,
                    'method' => $p->payment_method,
                    'paid_at' => $p->payment_date,
                ]),
            ],
        ]);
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


    public function returnInvoice()
    {

    }
}
