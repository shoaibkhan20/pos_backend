<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            // Add polymorphic columns first
            $table->morphs('itemable');
        });
        // ============================
        // Step 2: Fill polymorphic columns
        // ============================
        DB::table('sale_items')->get()->each(function ($item) {
            if ($item->is_borrowed_item) {
                DB::table('sale_items')
                    ->where('id', $item->id)
                    ->update([
                        'itemable_type' => \App\Models\BorrowItem::class,
                        'itemable_id' => $item->borrow_item_id,
                    ]);
            } elseif ($item->variant_id) {
                DB::table('sale_items')
                    ->where('id', $item->id)
                    ->update([
                        'itemable_type' => \App\Models\ProductVariant::class,
                        'itemable_id' => $item->variant_id,
                    ]);
            }
            // You can add more rules here for catalogues if needed
        });
        // ============================
        // Step 3: Remove old columns
        // ============================
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropForeign(['variant_id']);
            $table->dropForeign(['borrow_item_id']);
            $table->dropColumn(['variant_id', 'is_borrowed_item', 'borrow_item_id']);
        });
    }

    public function down(): void
    {
        // This would restore the old columns
        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->boolean('is_borrowed_item')->default(false);
            $table->foreignId('borrow_item_id')->nullable()->constrained('borrow_items')->nullOnDelete();
            
            $table->dropMorphs('itemable');
        });
    }
};
