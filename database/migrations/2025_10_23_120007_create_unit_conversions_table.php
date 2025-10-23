<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->onDelete('cascade'); // product-specific conversion
            $table->foreignId('from_unit_id')->constrained('units')->onDelete('cascade'); // e.g., Box
            $table->foreignId('to_unit_id')->constrained('units')->onDelete('cascade'); // e.g., PCS
            $table->decimal('conversion_factor', 10, 2)->default(1); // e.g., 1 Box = 100 PCS
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_conversions');
    }
};
