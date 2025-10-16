<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

use App\Models\VariantValue;

class VariantValueSeeder extends Seeder
{
    public function run(): void
    {
        // Example for Color attribute
        $colorId = 1; // Assuming 'Color' attribute has ID 1
        $sizeId  = 2; // Assuming 'Size' attribute has ID 2

        VariantValue::insert([
            ['attribute_id' => $colorId, 'value' => 'Red', 'display_order' => 1],
            ['attribute_id' => $colorId, 'value' => 'Blue', 'display_order' => 2],
            ['attribute_id' => $colorId, 'value' => 'Black', 'display_order' => 3],

            ['attribute_id' => $sizeId, 'value' => 'Small', 'display_order' => 1],
            ['attribute_id' => $sizeId, 'value' => 'Medium', 'display_order' => 2],
            ['attribute_id' => $sizeId, 'value' => 'Large', 'display_order' => 3],
        ]);
    }
}
