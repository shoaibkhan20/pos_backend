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
        Schema::create('supplier_account_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_account_id')
                ->constrained('supplier_accounts')
                ->cascadeOnDelete();
            // Link to payment if this is a payment entry
            $table->foreignId('supplier_payment_id')->nullable()->constrained()->cascadeOnDelete();
            // Transaction type
            $table->enum('type', ['debit', 'credit', 'return', 'adjustment'])->index();
            // Transaction amount
            $table->decimal('amount', 15, 2);
            // Running balance after this transaction
            $table->decimal('balance_after', 15, 2);
            // Optional remarks
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_account_transactions');
    }
};
