<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\TaxType;

class TaxTypeSeeder extends Seeder
{
    public function run(): void
    {
        TaxType::insert([
            ['name' => 'GST', 'rate' => 18.00],
        ]);
    }
}
