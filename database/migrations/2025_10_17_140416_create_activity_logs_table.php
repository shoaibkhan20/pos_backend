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
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            // 👤 User who performed the action
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete(); // delete user => keep log, set user_id to null
            // 🏷️ Type of action (CRUD + business actions)
            $table->enum('action_type', [
                'create', 'update', 'delete', 'view',
                'login', 'logout', 'sale', 'restock',
                'price_update', 'stock_adjustment',
            ])->index();
            // 🔄 Polymorphic reference to any model (e.g. Product, Sale, Customer, etc.)
            $table->string('model_type')->nullable()->index(); // e.g. App\Models\Product
            $table->unsignedBigInteger('model_id')->nullable()->index();
            // 📜 Optional short description or title for easy viewing
            $table->string('title')->nullable();
            // 🧾 Detailed explanation or data snapshot
            $table->text('description')->nullable();

            // 🧩 Store contextual data like changed fields, totals, sale items, etc.
            $table->json('meta')->nullable();

            // 🌐 Audit info
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();

            // 🕒 Timestamps
            $table->timestamps();

            // Composite index for fast lookups
            $table->index(['model_type', 'model_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
