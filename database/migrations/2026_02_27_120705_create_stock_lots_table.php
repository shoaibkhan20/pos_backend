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
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->string('itemable_type');
            $table->unsignedBigInteger('itemable_id');
            $table->integer('quantity');
            $table->integer('remaining_qty');
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->string('source')->nullable(); // e.g., 'Add Product', 'Purchase'
            $table->timestamps();
            
            $table->index(['itemable_type', 'itemable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_lots');
    }
};
