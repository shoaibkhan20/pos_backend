<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::create([
            'name' => 'SuperAdmin',
            'email' => 'muhammadshoaibk065@gmail.com',
            'mobile' => '12345678', // Changed from 'phone' to 'mobile'
            'cnic' => '1234567890123', // Add CNIC field
            'password' => Hash::make('password123'),
        ]);
        
        User::create([
            'name' => 'uzair',
            'email' => 'muhammaduzair2542@gmail.com',
            'password' =>Hash::make('password123'),
            'mobile' => '030012345671',
            'cnic' => '12345-6789012-3',
        ]);

    }
}
