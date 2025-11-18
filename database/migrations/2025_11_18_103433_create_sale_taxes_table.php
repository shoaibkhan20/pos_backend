<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('name')->nullable();               // e.g., 'service_tax'
            $table->decimal('rate', 5, 2)->nullable();        // percent
            $table->decimal('amount', 12, 2);     // calculated amount
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_taxes');
    }
};
