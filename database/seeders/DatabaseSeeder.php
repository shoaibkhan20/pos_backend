<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            ProductTypeSeeder::class,
            CategorySeeder::class,
            BrandSeeder::class,
            UnitSeeder::class,
            TaxTypeSeeder::class,
            VariantAttributeSeeder::class,
            VariantValueSeeder::class,
            CustomerTypeSeeder::class,
            CurrencySeeder::class,
            // ProductSeeder::class,
        ]);
    }
}
