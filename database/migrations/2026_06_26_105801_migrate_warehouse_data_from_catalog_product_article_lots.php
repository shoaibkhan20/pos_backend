<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Step 1: Migrate existing location data into the new warehouse_locations table
        $lots = DB::table('catalog_product_article_lots')
            ->whereNotNull('warehouse_location')
            ->orWhereNotNull('rack_number')
            ->get();

        if ($lots->isNotEmpty()) {
            $inserts = [];
            foreach ($lots as $lot) {
                $inserts[] = [
                    'locatable_type' => 'App\\Models\\CatalogProductArticleLot',
                    'locatable_id'   => $lot->id,
                    'warehouse_location' => $lot->warehouse_location,
                    'rack_number'        => $lot->rack_number,
                    'quantity'           => $lot->quantity,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ];
            }
            DB::table('warehouse_locations')->insert($inserts);
        }

        // Step 2: Drop the old columns from the lots table
        Schema::table('catalog_product_article_lots', function (Blueprint $table) {
            $table->dropColumn(['warehouse_location', 'rack_number']);
        });
    }

    public function down(): void
    {
        // Re-add the columns
        Schema::table('catalog_product_article_lots', function (Blueprint $table) {
            $table->string('warehouse_location')->nullable()->after('quantity');
            $table->string('rack_number')->nullable()->after('warehouse_location');
        });

        // Restore data from warehouse_locations back to the lots table (first location only)
        $locations = DB::table('warehouse_locations')
            ->where('locatable_type', 'App\\Models\\CatalogProductArticleLot')
            ->get()
            ->groupBy('locatable_id');

        foreach ($locations as $lotId => $locs) {
            $first = $locs->first();
            DB::table('catalog_product_article_lots')
                ->where('id', $lotId)
                ->update([
                    'warehouse_location' => $first->warehouse_location,
                    'rack_number'        => $first->rack_number,
                ]);
        }

        // Clean up migrated records
        DB::table('warehouse_locations')
            ->where('locatable_type', 'App\\Models\\CatalogProductArticleLot')
            ->delete();
    }
};
