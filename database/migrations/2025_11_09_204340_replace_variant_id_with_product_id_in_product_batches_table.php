<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // ✅ 1. Add new product_id column (nullable temporarily for backfill)
            if (!Schema::hasColumn('product_batches', 'product_id')) {
                $table->foreignId('product_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('products')
                    ->onDelete('cascade');
            }
        });

        // ✅ 2. Backfill product_id using existing variant_id → product_id mapping
        // This ensures all current data remains valid.
        try {
            DB::statement("
                UPDATE product_batches pb
                JOIN product_variants pv ON pb.variant_id = pv.id
                SET pb.product_id = pv.product_id
                WHERE pb.product_id IS NULL
            ");
        } catch (\Throwable $e) {
            // Ignore if no matching variant data or variant_id column already removed
        }

        Schema::table('product_batches', function (Blueprint $table) {
            // // ✅ 3. Drop old foreign key & variant_id column safely
            // if (Schema::hasColumn('product_batches', 'variant_id')) {
            //     $table->dropForeign(['variant_id']);
            //     $table->dropColumn('variant_id');
            // }
            // ✅ 4. Make product_id non-nullable after backfill
            $table->foreignId('product_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // ✅ 1. Recreate variant_id column for rollback
            $table->foreignId('variant_id')
                ->nullable()
                ->constrained('product_variants')
                ->onDelete('cascade');
            // ✅ 2. Backfill variant_id from product_id using one variant per product (optional)
            try {
                DB::statement("
                    UPDATE product_batches pb
                    JOIN product_variants pv ON pb.product_id = pv.product_id
                    SET pb.variant_id = pv.id
                    WHERE pb.variant_id IS NULL
                ");
            } catch (\Throwable $e) {
                // Ignore if mapping not needed
            }

            // ✅ 3. Drop product_id (revert structure)
            $table->dropForeign(['product_id']);
            $table->dropColumn('product_id');
        });
    }
};
