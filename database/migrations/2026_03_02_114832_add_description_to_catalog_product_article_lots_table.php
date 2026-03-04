<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_product_article_lots', function (Blueprint $table) {
            $table->text('description')
                  ->nullable()
                  ->after('rack_number');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_product_article_lots', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};