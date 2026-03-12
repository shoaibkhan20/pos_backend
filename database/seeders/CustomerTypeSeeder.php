<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerType;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CustomerTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // ✅ create() returns the model instance with ->id
        $type = CustomerType::create([
            'name' => 'walk-in'
        ]);

        Customer::create([
            'customer_type_id' => $type->id,
            'name' => 'Walk-in',
            'phone' => '0000000000',
            'email' => 'walk-in@gmail.com',
            'address' => 'Current Shop Address',
            'ntn' => '0000000',
        ]);
    }
}
