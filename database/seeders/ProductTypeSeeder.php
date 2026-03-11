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
            ['name' => 'Single', 'description' => 'Single items'],
            ['name' => 'Variable', 'description' => 'multi variant items'],
            ['name' => 'Catalogue','description'=>'catalogue books'],
        ]);
    }
}
