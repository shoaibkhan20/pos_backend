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
        Schema::create('sale_customers', function (Blueprint $table) {
            $table->id();

            // 🔗 Relationship to sale
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();

            // 🧍 Either linked customer or anonymous info
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();

            // 🧾 Optional ad-hoc customer details
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_email')->nullable();

            // 🕓 Metadata
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_customers');
    }
};
