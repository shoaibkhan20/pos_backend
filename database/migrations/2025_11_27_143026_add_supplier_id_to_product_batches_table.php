<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('product_batches', function (Blueprint $table) {
            // Check if column exists
            if (! Schema::hasColumn('product_batches', 'supplier_id')) {
                // Create column and FK
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->foreign('supplier_id')
                    ->references('id')
                    ->on('suppliers')
                    ->nullOnDelete();
            } else {
                // Column exists, ensure correct type
                $table->unsignedBigInteger('supplier_id')->nullable()->change();

                // Only add FK if it doesn't exist
                $sm = Schema::getConnection()->getDoctrineSchemaManager();
                $foreignKeys = array_map(fn ($fk) => $fk->getLocalColumns()[0], $sm->listTableForeignKeys('product_batches'));
                if (! in_array('supplier_id', $foreignKeys)) {
                    $table->foreign('supplier_id')
                        ->references('id')
                        ->on('suppliers')
                        ->nullOnDelete();
                }
            }
        });
    }

    public function down()
    {
        Schema::table('product_batches', function (Blueprint $table) {
            if (Schema::hasColumn('product_batches', 'supplier_id')) {
                $table->dropForeign(['supplier_id']);
            }
        });
    }
};
