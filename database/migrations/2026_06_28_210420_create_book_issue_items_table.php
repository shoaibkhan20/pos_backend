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
        Schema::create('book_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_issue_id')->constrained('book_issues')->cascadeOnDelete();
            $table->foreignId('catalogue_book_id')->constrained('catalogue_books')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->enum('status', ['issued', 'returned', 'lost'])->default('issued');
            $table->date('actual_return_date')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('book_issue_items');
    }
};
