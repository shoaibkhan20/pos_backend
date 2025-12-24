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
                'items'=> $sale->items->count(),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Invoices fetched successfully',
            'data' => $data,
        ]);
    }

    // public function index()
    // {
    //     $invoices = Invoice::query()
    //         ->select(['id', 'invoice_number', 'sale_id'])
    //         ->with([
    //             // Sale base info
    //             'sale:id,customer_id,total_amount,grand_total,discount_amount,sale_date,payment_method,status',
    //             'sale.customer:id,name,customer_type_id',
    //             'sale.customer.type:id,name',
    //             // Sale items and variant details
    //             'sale.items:id,sale_id,variant_id,quantity,unit_price,tax_rate,total_price',
    //             'sale.items.variant:id,product_id,sku,variant_value_id',
    //             'sale.items.variant.product:id,name,sku_prefix',
    //             // Sale payments
    //             'sale.payments:id,sale_id,payment_method,amount,card_type,reference_number,received_by,payment_date',
    //             // Sale taxes
    //             'sale.taxes:id,sale_id,name,rate,amount',
    //         ])
    //         ->addSelect([
    //             'total_paid' => SalePayment::selectRaw('COALESCE(SUM(amount),0)')
    //                 ->whereColumn('sale_id', 'invoices.sale_id'),
    //         ])
    //         ->orderByDesc('invoices.id')
    //         ->paginate(20);

    //     $data = $invoices->map(function ($inv) {
    //         $sale = $inv->sale;
    //         // Map sale items
    //         $items = $sale->items->map(function ($item) {
    //             return [
    //                 'product_name' => $item->variant->product->name ?? null,
    //                 // 'sku' =>  !empty($item->variant->variant_value_id) ? $item->variant->sku : ($item->variant->product->sku_prefix ?? null),
    //                 'warehouse_location'=>$item->variant->product->latestBatch->warehouse_location??null,
    //                 'quantity' => $item->quantity,
    //                 'unit_price' => $item->unit_price,
    //                 'tax_rate' => $item->tax_rate,
    //                 'tax_amount' => $item->tax_amount,
    //                 'total_price' => $item->total_price,
    //             ];
    //         });

    //         // Map payments
    //         $payments = $sale->payments->map(function ($p) {
    //             return [
    //                 'method' => $p->payment_method,
    //                 'amount' => $p->amount,
    //                 // 'card_type' => $p->card_type,
    //                 'reference_number' => $p->reference_number,
    //                 'received_by' => [
    //                     'name'=>$p->receivedBy->name,
    //                     'email'=>$p->receivedBy->email,
    //                     'role'=>$p->receivedBy->roles()->first()?->name,
    //                 ],
    //                 'payment_date' => $p->payment_date,
    //             ];
    //         });

    //         // Map sale-level taxes
    //         $taxes = $sale->taxes->map(function ($t) {
    //             return [
    //                 // 'name' => $t->name,
    //                 'rate' => $t->rate,
    //                 'amount' => $t->amount,
    //             ];
    //         });

    //         $grand = $sale->grand_total ?? 0;
    //         $paid = $inv->total_paid ?? 0;

    //         return [
    //             'invoice_number' => $inv->invoice_number,
    //             'sale_date' => $sale->sale_date,
    //             'customer_name' => $sale->customer->name ?? 'Walk-in',
    //             'customer_type' => $sale->customer->type->name ?? '-',
    //             'total_amount' => $grand,
    //             'total_paid' => $paid,
    //             'balance' => $grand - $paid,
    //             'discount' => $sale->discount_amount,
    //             'tax_amount' => $sale->tax_amount,
    //             'status' => $sale->status,
    //             // 'payment_method' => $sale->payment_method,
    //             'items' => $items,
    //             'payments' => $payments,
    //             'sale_taxes' => $taxes,
    //         ];
    //     });

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Invoices fetched successfully',
    //         'data' => $data,
    //     ]);
    // }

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
        $sale = Invoice::with('sale', 'sale.customer', 'sale.payments')
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if (!$sale) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sale found',
            'data' => $sale,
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


    public function returnInvoice(){
        
    }
}
