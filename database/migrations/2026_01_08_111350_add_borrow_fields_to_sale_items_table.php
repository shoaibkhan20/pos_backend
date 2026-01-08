<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {

            // // 1. Drop existing FK on variant_id
            // $table->dropForeign(['variant_id']);

            // // 2. Make variant_id nullable
            // $table->foreignId('variant_id')
            //     ->nullable()
            //     ->change();

            // // 3. Re-add FK constraint
            // $table->foreign('variant_id')
            //     ->references('id')
            //     ->on('product_variants')
            //     ->cascadeOnDelete();

            // 4. Existing additions (unchanged)
            $table->boolean('is_borrowed_item')
                ->default(false)
                ->after('variant_id');

            $table->foreignId('borrow_item_id')
                ->nullable()
                ->after('is_borrowed_item')
                ->constrained('borrow_items')
                ->nullOnDelete();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {

            $table->dropForeign(['borrow_item_id']);
            $table->dropColumn(['borrow_item_id', 'is_borrowed_item']);

            $table->dropForeign(['variant_id']);
            $table->foreignId('variant_id')
                ->nullable(false)
                ->change();

            $table->foreign('variant_id')
                ->references('id')
                ->on('product_variants')
                ->cascadeOnDelete();
        });
    }
};
