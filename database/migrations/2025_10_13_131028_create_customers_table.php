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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            // FK should be nullable if we plan to SET NULL
            $table->unsignedBigInteger('customer_type_id')->nullable();

            $table->string('name');
            $table->string('phone')->nullable()->unique();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('ntn')->nullable();
            $table->timestamps();
            // Proper FK behavior
            $table->foreign('customer_type_id')
                ->references('id')
                ->on('customer_types')
                ->nullOnDelete(); // translates to ON DELETE SET NULL
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
