<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_item_returns', function (Blueprint $table) {
            $table->id();

            $table->foreignId('purchase_item_id')
                ->constrained('purchase_items')
                ->cascadeOnDelete();

            $table->integer('quantity');

            $table->string('reason');

            $table->text('remarks')->nullable();

            $table->timestamps();

            // Guardrails
            $table->index( 'purchase_item_id');
            $table->index('reason');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_item_returns');
    }
};
