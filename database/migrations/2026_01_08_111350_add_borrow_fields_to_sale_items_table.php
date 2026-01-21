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
        });
    }
};
