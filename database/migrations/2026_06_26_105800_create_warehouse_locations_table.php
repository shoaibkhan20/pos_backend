<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('warehouse_locations', function (Blueprint $table) {
            $table->id();

            $table->string('locatable_type');   // Polymorphic model class
            $table->unsignedBigInteger('locatable_id'); // Polymorphic model ID

            $table->string('warehouse_location')->nullable();
            $table->string('rack_number')->nullable();
            $table->integer('quantity')->default(0);

            $table->timestamps();

            $table->index(['locatable_type', 'locatable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_locations');
    }
};
