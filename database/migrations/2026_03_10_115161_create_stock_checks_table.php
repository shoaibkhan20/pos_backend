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
        Schema::create('stock_checks', function (Blueprint $table) {
            $table->id();
            $table->morphs('checkable');
            $table->foreignId('flagged_by')->constrained('users');
            $table->enum('status', [
                'stock-check',
                'inspecting',
                'damaged',
                'resolved',
            ])->default('stock-check');

            $table->unsignedInteger('damaged_quantity')->nullable();
            $table->text('damage_notes')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users');

            $table->timestamp('flagged_at');
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_checks');
    }
};
