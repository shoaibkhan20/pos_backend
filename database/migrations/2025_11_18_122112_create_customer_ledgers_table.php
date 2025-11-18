<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('customer_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            // Balance semantics (IMPORTANT):
            //   positive = customer has overpaid / credit (you owe customer)
            //   negative = customer owes you (payable / receivable for your business)
            $table->decimal('balance', 15, 2)->default(0)->index();
            $table->timestamps();

            $table->unique('customer_id'); // one ledger row per customer
        });
    }

    public function down()
    {
        Schema::dropIfExists('customer_ledgers');
    }
};
