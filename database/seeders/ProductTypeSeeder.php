<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\ProductType;
class ProductTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        ProductType::insert([
            ['name' => 'Physical', 'description' => 'Tangible items stored in inventory'],
            ['name' => 'Service', 'description' => 'Non-physical, rendered upon purchase'],
            ['name' => 'Digital', 'description' => 'Downloadable or licensed digital goods'],
        ]);
    }
}
