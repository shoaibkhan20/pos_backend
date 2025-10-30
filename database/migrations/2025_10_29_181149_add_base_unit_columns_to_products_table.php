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
        Schema::table('products', function (Blueprint $table) {
            $table->string('base_unit_name')->nullable()->after('unit_value');
            $table->decimal('base_unit_value', 10, 4)->nullable()->after('base_unit_name');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // 🔹 Rollback (remove columns)
            $table->dropColumn(['base_unit_name', 'base_unit_value']);
        });
    }
};
