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
            ['name' => 'GST 18%', 'rate' => 18.00],
            ['name' => 'VAT 5%', 'rate' => 5.00],
            ['name' => 'No Tax', 'rate' => 0.00],
        ]);
    }
}
