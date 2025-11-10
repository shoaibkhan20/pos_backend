<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // 🔹 Safely drop the foreign key first (if it exists)
            if (Schema::hasColumn('product_batches', 'variant_id')) {
                try {
                    $table->dropForeign(['variant_id']);
                } catch (\Throwable $e) {
                    // ignore if already dropped
                }

                // 🔹 Drop the variant_id column
                $table->dropColumn('variant_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // 🔹 Add back variant_id with foreign key for rollback
            if (!Schema::hasColumn('product_batches', 'variant_id')) {
                $table->foreignId('variant_id')
                    ->nullable()
                    ->constrained('product_variants')
                    ->onDelete('cascade');
            }
        });
    }
};
