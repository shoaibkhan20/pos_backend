<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogue_books', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('picture')->nullable();
            $table->date('date');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('available_quantity')->nullable();
            $table->enum('status', [
                'available',
                'partially_issued',
                'unavailable',
                'missing',
            ])->default('available');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogue_books');
    }
};