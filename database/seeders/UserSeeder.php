<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;
Use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::create([
            'name'        => 'Test User',
            'email'       => 'muhammadshoaibk065@gmail.com',
            'phone'       => '03326958702',
            'password'    => Hash::make('password123'),
            'verified_at' => now(), // ✅ use your column name
            'remember_token' => Str::random(10),
        ]);
    }
}
