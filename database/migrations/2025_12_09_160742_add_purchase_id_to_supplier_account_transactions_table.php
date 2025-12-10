<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_account_transactions', function (Blueprint $table) {
            $table->foreignId('purchase_id')
                  ->nullable()
                  ->constrained('purchases')
                  ->cascadeOnDelete()
                  ->after('supplier_account_id'); // optional, place column after supplier_account_id
        });
    }

    public function down(): void
    {
        Schema::table('supplier_account_transactions', function (Blueprint $table) {
            $table->dropForeign(['purchase_id']);
            $table->dropColumn('purchase_id');
        });
    }
};
