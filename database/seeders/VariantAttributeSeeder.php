<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\VariantAttribute;

class VariantAttributeSeeder extends Seeder
{
    public function run(): void
    {
        VariantAttribute::insert([
            ['name' => 'Color', 'display_order' => 1],
            ['name' => 'Size', 'display_order' => 2],
            ['name' => 'Material', 'display_order' => 3],
        ]);
    }
}
