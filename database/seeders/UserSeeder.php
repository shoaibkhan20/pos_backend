<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::create([
            'name' => 'Super Admin',
            'email' => 'muhammadshoaibk065@gmail.com',
            'mobile' => '12345678', // Changed from 'phone' to 'mobile'
            'cnic' => '1234567890123', // Add CNIC field
            'password' => Hash::make('password123'),
        ]);

        User::create([
            'name' => 'Nasir',
            'email' => 'abdulnasir9323@gmail.com',
            'mobile' => '123456789', // Changed from 'phone' to 'mobile'
            'cnic' => '12345678909123', // Add CNIC field
            'password' => Hash::make('password123'),
        ]);
    }
}
