<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

use App\Models\Category;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        Category::insert([
            ['name' => 'Electronics'],
            ['name' => 'Clothing'],
            ['name' => 'Accessories'],
            ['name' => 'Groceries'],
        ]);
    }
}
