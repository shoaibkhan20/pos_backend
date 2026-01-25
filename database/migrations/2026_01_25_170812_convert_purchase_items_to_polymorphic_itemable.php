<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        /**
         * STEP 1: Add polymorphic columns (nullable first)
         */
        Schema::table('purchase_items', function (Blueprint $table) {
            // Add polymorphic columns first
            $table->morphs('itemable');
        });
        /**
         * STEP 2: Backfill existing records
         * Priority:
         *  - variant_id → ProductVariant
         *  - product_id  → Product (fallback, if any legacy rows exist)
         */
        DB::table('purchase_items')
            ->whereNotNull('variant_id')
            ->update([
                'itemable_id' => DB::raw('variant_id'),
                'itemable_type' => 'App\\Models\\ProductVariant',
            ]);
        DB::table('purchase_items')
            ->whereNull('variant_id')
            ->whereNotNull('product_id')
            ->update([
                'itemable_id' => DB::raw('product_id'),
                'itemable_type' => 'App\\Models\\Product',
            ]);
        /**
         * STEP 3: Safety check (optional but recommended)
         * Ensure no rows are left unmigrated
         */
        $unmigratedCount = DB::table('purchase_items')
            ->whereNull('itemable_id')
            ->count();
        if ($unmigratedCount > 0) {
            throw new RuntimeException(
                "PurchaseItems polymorphic migration failed: {$unmigratedCount} rows not migrated."
            );
        }
        /**
         * STEP 4: Drop legacy foreign keys + columns
         */
        Schema::table('purchase_items', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_items', 'variant_id')) {
                $table->dropForeign(['variant_id']);
                $table->dropColumn('variant_id');
            }

            if (Schema::hasColumn('purchase_items', 'product_id')) {
                $table->dropForeign(['product_id']);
                $table->dropColumn('product_id');
            }
        });
        /**
         * STEP 5: Enforce polymorphic integrity
         */
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->index(['itemable_id', 'itemable_type'], 'purchase_items_itemable_index');
        });
    }

    public function down(): void
    {
        /**
         * Rollback strategy:
         * Re-add legacy columns (NO data restoration guaranteed)
         */
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();

            $table->dropIndex('purchase_items_itemable_index');
            $table->dropColumn(['itemable_id', 'itemable_type']);
        });
    }
};
