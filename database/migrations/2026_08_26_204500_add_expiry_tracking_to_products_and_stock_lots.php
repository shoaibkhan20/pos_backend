<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add expiry_date to stock_lots
        Schema::table('stock_lots', function (Blueprint $table) {
            $table->date('expiry_date')->nullable()->after('supplier_id');
        });

        // 2. Add expiry_threshold to products with default of 10 days
        Schema::table('products', function (Blueprint $table) {
            $table->integer('expiry_threshold')->default(10)->after('barcode');
        });

        // 3. Remove expiry_date from product_batches (clean up duplicate expiry fields)
        if (Schema::hasColumn('product_batches', 'expiry_date')) {
            Schema::table('product_batches', function (Blueprint $table) {
                $table->dropColumn('expiry_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Re-add expiry_date to product_batches
        Schema::table('product_batches', function (Blueprint $table) {
            $table->date('expiry_date')->nullable()->after('manufacture_date');
        });

        // 2. Drop expiry_threshold from products
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('expiry_threshold');
        });

        // 3. Drop expiry_date from stock_lots
        Schema::table('stock_lots', function (Blueprint $table) {
            $table->dropColumn('expiry_date');
        });
    }
};
