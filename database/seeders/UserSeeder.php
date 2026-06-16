<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('users')->insert([
            [
                'name'     => 'Admin',
                'email'    => 'admin@gmail.com',
                'password' => Hash::make('12345678'),
            ],
            [
                'name'     => 'User',
                'email'    => 'user@gmail.com',
                'password' => Hash::make('12345678'),
            ],
            [
                'name'     => 'User 3',
                'email'    => 'user3@gmail.com',
                'password' => Hash::make('12345678'),
            ],
        ]);
    }
}
