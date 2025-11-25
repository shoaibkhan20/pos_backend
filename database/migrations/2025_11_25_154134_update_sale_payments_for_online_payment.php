<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_payments', function (Blueprint $table) {
            // Drop the old reference_number column
            $table->dropColumn('reference_number');
            // Add payment_option_id column for online payments
            $table->foreignId('payment_option_id')
                ->nullable()
                ->constrained('payment_options')
                ->nullOnDelete()
                ->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('sale_payments', function (Blueprint $table) {
            // Revert changes
            $table->string('reference_number')->nullable()->after('card_type');
            $table->dropForeign(['payment_option_id']);
            $table->dropColumn('payment_option_id');
        });
    }
};
