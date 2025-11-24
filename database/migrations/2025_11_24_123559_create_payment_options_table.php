<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('payment_options', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('shortcode')->nullable();       // e.g. "Easypaisa", "Jazzcash"
            $table->string('payment_type');                // e.g. "mobile", "bank", "wallet"
            $table->string('account_number')->nullable();  // e.g. account/IBAN
            $table->boolean('is_active')->default(true);   // toggle in UI later
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_options');
    }
};
