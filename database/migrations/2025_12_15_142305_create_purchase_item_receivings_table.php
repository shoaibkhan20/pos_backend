<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_item_receivings', function (Blueprint $table) {
            $table->id();

            // Link to purchase_item
            $table->foreignId('purchase_item_id')
                ->constrained('purchase_items')
                ->cascadeOnDelete();

            $table->integer('received_quantity');

            $table->timestamp('received_at')->useCurrent();

            $table->string('batch_no')->nullable();

            $table->text('remarks')->nullable();

            $table->timestamps();

            // Indexes for fast queries
            $table->index(['purchase_item_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_item_receivings');
    }
};
