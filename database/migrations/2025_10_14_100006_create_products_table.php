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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku_prefix')->nullable();
            $table->foreignId('product_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('unit_value')->nullable();
            $table->foreignId('tax_type_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('applicable_tax', 8, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('article_number')->nullable();
            $table->string('book_number')->nullable();
            $table->string('warehouse_location')->nullable();
            $table->string('rack_number')->nullable();
            $table->decimal('base_price', 10, 2)->nullable();
            $table->boolean('is_variant_product')->default(false);
            $table->string('barcode')->nullable();
            $table->string('lot_number')->nullable();
            $table->timestamps();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
