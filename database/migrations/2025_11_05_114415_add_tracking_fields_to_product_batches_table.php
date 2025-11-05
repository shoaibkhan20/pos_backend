<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // 🔹 Pricing and tax info
            $table->decimal('purchase_price', 10, 2)->nullable()->after('lot_number');
            $table->decimal('selling_price', 10, 2)->nullable()->after('purchase_price');
            $table->decimal('applicable_tax', 5, 2)->nullable()->after('selling_price');
            // 🔹 Supplier and tracking details
            $table->foreignId('supplier_id')->nullable()->after('applicable_tax')->constrained()->nullOnDelete();
            $table->date('received_date')->nullable()->after('expiry_date');
            $table->foreignId('received_by')->nullable()->after('received_date')->constrained('users')->nullOnDelete();
            // 🔹 Status and remarks
            $table->string('status')->default('active')->after('received_by');
            $table->text('remarks')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropColumn([
                'purchase_price',
                'selling_price',
                'applicable_tax',
                'received_date',
                'status',
                'remarks',
            ]);

            $table->dropForeign(['supplier_id']);
            $table->dropColumn('supplier_id');

            $table->dropForeign(['received_by']);
            $table->dropColumn('received_by');
        });
    }
};