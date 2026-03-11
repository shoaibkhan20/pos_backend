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
            'name' => 'Shoaib',
            'email' => 'muhammadshoaibk065@gmail.com',
            'mobile' => '12345678123', // Changed from 'phone' to 'mobile'
            'cnic' => '1234567894123', // Add CNIC field
            'password' => Hash::make('123456'),
        ]);
        User::create([
            'name' => 'uzair',
            'email' => 'muhammaduzair2542@gmail.com',
            'password' =>Hash::make('123456'),
            'mobile' => '030012345671',
            'cnic' => '12345-6789312-3',
        ]);
        User::create([
            'name' => 'Shahnawaz',
            'email' => 'shahnawaznaveed261@gmail.com',
            'password' =>Hash::make('123456'),
            'mobile' => '03001234531',
            'cnic' => '12345-6789012-3',
        ]);
        User::create([
            'name' => 'Shahzaib',
            'email' => 'shahzaib.mehfooz175@gmail.com',
            'password' =>Hash::make('123456'),
            'mobile' => '03001223531',
            'cnic' => '12345-6349012-3',
        ]);

    }
}
