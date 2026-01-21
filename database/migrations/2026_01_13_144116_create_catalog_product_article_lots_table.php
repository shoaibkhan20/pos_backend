<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_product_article_lots', function (Blueprint $table) {
            $table->id();

            $table->foreignId('article_id')
                ->constrained('catalog_product_articles')
                ->cascadeOnDelete();
    
            $table->foreignId('supplier_id')
                ->nullable()
                ->constrained('suppliers')
                ->nullOnDelete();

            $table->string('lot_number')->unique(); // Lot identifier
            $table->integer('quantity')->default(0);

            $table->string('warehouse_location')->nullable(); // Storage location or warehouse section
            $table->string('rack_number')->nullable(); // Storage location or warehouse section
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_product_article_lots');
    }
};
