<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_return_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']); // drop FK first
            $table->dropColumn('product_id');    // drop the column
        });
    }

    public function down(): void
    {
        Schema::table('pos_return_items', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
        });
    }
};

