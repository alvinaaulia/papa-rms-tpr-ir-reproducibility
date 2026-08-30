<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run()
    {
        $users = [
            [
                'name' => 'Direktur Utama',
                'email' => 'direktur@mascitra.com',
                'password' => Hash::make('password123'),
                'role' => 'direktur',
            ],
            [
                'name' => 'HRD',
                'email' => 'hrd@mascitra.com',
                'password' => Hash::make('password123'),
                'role' => 'hrd',
            ],
            [
                'name' => 'HRD',
                'email' => 'alvinaaulians@gmail.com',
                'password' => Hash::make('password123'),
                'role' => 'hrd',
            ],
            [
                'name' => 'Manajer Proyek',
                'email' => 'pm@mascitra.com',
                'password' => Hash::make('password123'),
                'role' => 'project manager',
            ],
            [
                'name' => 'Karyawan Contoh',
                'email' => 'karyawan@mascitra.com',
                'password' => Hash::make('password123'),
                'role' => 'karyawan',
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => $user['password'],
                    'role' => $user['role'],
                ]
            );
        }
    }
}
