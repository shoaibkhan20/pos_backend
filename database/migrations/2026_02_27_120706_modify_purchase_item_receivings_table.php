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
        Schema::table('purchase_item_receivings', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 2)->nullable()->after('received_quantity');
            $table->json('sale_prices')->nullable()->after('purchase_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_item_receivings', function (Blueprint $table) {
            $table->dropColumn('purchase_price');
            $table->dropColumn('sale_prices');
        });
    }
};
