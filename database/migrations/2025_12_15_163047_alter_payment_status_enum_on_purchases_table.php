<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
    ALTER TABLE purchases
    MODIFY payment_status
    ENUM('pending', 'due', 'paid', 'partial')
    NOT NULL
    DEFAULT 'due'
");

    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE purchases
            MODIFY payment_status
            ENUM('pending', 'paid', 'partial')
            NOT NULL
            DEFAULT 'pending'
        ");
    }
};
