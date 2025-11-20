<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    protected $fillable = [
        'sale_id',
        'invoice_number',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public static function generateNumber()
    {
        return DB::transaction(function () {
            $now = now();
            $prefix = $now->format('mdHiv'); // MMDDHHMMmmm

            // Pull the last invoice for this prefix with a FOR UPDATE lock
            $lastInvoice = Invoice::where('invoice_number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->latest('invoice_number')
                ->first();
            if ($lastInvoice) {
                $lastCounter = (int) substr($lastInvoice->invoice_number, strlen($prefix));
                $counter = $lastCounter + 1;
            } else {
                $counter = 1;
            }
            // Dynamic padding: ensures scalability without hard limits
            $counterLength = max(2, strlen((string) $counter));

            return $prefix.str_pad($counter, $counterLength, '0', STR_PAD_LEFT);
        });
    }
}
