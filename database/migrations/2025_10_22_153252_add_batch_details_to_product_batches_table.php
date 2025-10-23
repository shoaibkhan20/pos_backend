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
        Schema::table('product_batches', function (Blueprint $table) {
            $table->string('warehouse_location')->nullable()->after('quantity');
            $table->string('rack_number')->nullable()->after('warehouse_location');
            $table->decimal('base_price', 10, 2)->nullable()->after('rack_number');
            $table->string('lot_number')->nullable()->after('base_price');
        });
    }
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropColumn(['warehouse_location', 'rack_number', 'base_price', 'lot_number']);
        });
    }
};
