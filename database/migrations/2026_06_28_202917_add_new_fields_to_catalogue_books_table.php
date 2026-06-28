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
        Schema::table('catalogue_books', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 2)->nullable();
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->string('price_code')->nullable();
            $table->string('company_name')->nullable();
            $table->foreignId('catalogue_book_category_id')->nullable()->constrained('catalogue_book_categories')->nullOnDelete();
            $table->foreignId('catalogue_book_sub_category_id')->nullable()->constrained('catalogue_book_categories')->nullOnDelete();
            $table->string('location')->nullable();
            $table->timestamp('last_modified_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalogue_books', function (Blueprint $table) {
            $table->dropForeign(['catalogue_book_category_id']);
            $table->dropForeign(['catalogue_book_sub_category_id']);
            $table->dropColumn([
                'purchase_price',
                'sale_price',
                'price_code',
                'company_name',
                'catalogue_book_category_id',
                'catalogue_book_sub_category_id',
                'location',
                'last_modified_date'
            ]);
        });
    }
};
