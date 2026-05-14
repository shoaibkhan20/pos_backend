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
        Schema::table('catalogue_product_attributes', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->renameColumn('product_id', 'article_id');
        });

        Schema::table('catalogue_product_attributes', function (Blueprint $table) {
            $table->foreign('article_id')
                  ->references('id')->on('catalog_product_articles')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogue_product_attributes', function (Blueprint $table) {
            $table->dropForeign(['article_id']);
            $table->renameColumn('article_id', 'product_id');
        });

        Schema::table('catalogue_product_attributes', function (Blueprint $table) {
            $table->foreign('product_id')
                  ->references('id')->on('products')
                  ->onDelete('cascade');
        });
    }
};
