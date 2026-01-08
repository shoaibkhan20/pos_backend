<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('borrow_items', function (Blueprint $table) {
            $table->id();
            // Ownership: borrow item exists only within a sale
            $table->foreignId('sale_id')
                ->constrained()
                ->cascadeOnDelete();
            // Borrow item data (non-reusable, free-form)
            $table->string('item_name');
            $table->string('supplier_name')->nullable();
            // Audit
            $table->timestamps();
        });
    }



    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('borrow_items');
    }
};
