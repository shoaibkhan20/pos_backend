<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Migrate existing data into the new child table
        $existingIssues = DB::table('book_issues')
            ->whereNotNull('catalogue_book_id')
            ->get();

        foreach ($existingIssues as $issue) {
            DB::table('book_issue_items')->insert([
                'book_issue_id' => $issue->id,
                'catalogue_book_id' => $issue->catalogue_book_id,
                'quantity' => $issue->quantity,
                'status' => $issue->status,
                'actual_return_date' => $issue->actual_return_date,
                'created_at' => $issue->created_at,
                'updated_at' => $issue->updated_at,
            ]);
        }

        // 2) Drop old columns from book_issues
        Schema::table('book_issues', function (Blueprint $table) {
            $table->dropForeign(['catalogue_book_id']);
            $table->dropColumn(['catalogue_book_id', 'quantity']);
        });

        // 3) Change status enum to include 'partial'
        // Using raw SQL because Laravel doesn't support modifying enums directly
        DB::statement("ALTER TABLE book_issues MODIFY COLUMN status ENUM('issued', 'returned', 'lost', 'partial') DEFAULT 'issued'");
    }

    public function down(): void
    {
        // Re-add the old columns
        Schema::table('book_issues', function (Blueprint $table) {
            $table->foreignId('catalogue_book_id')->nullable()->constrained('catalogue_books')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
        });

        // Restore status enum without 'partial'
        DB::statement("ALTER TABLE book_issues MODIFY COLUMN status ENUM('issued', 'returned', 'lost') DEFAULT 'issued'");

        // Migrate data back from items to the parent (best-effort: takes the first item)
        $items = DB::table('book_issue_items')->get();
        foreach ($items as $item) {
            DB::table('book_issues')
                ->where('id', $item->book_issue_id)
                ->update([
                    'catalogue_book_id' => $item->catalogue_book_id,
                    'quantity' => $item->quantity,
                ]);
        }
    }
};
