<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // 🔹 Add has_variation flag
            if (!Schema::hasColumn('product_batches', 'has_variation')) {
                $table->boolean('has_variation')
                    ->default(false)
                    ->after('product_id')
                    ->comment('Indicates whether this batch contains variant items');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            if (Schema::hasColumn('product_batches', 'has_variation')) {
                $table->dropColumn('has_variation');
            }
        });
    }
};
