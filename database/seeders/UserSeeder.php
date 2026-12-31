<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Create the demonstration users for both platform roles.
     */
    public function run(): void
    {
        $users = [
            [
                'name' => 'Administrador',
                'email' => 'admin@tienditamx.mx',
                'password' => 'admin123',
                'role' => User::ROLE_ADMINISTRADOR,
            ],
            [
                'name' => 'Caja',
                'email' => 'caja@tienditamx.mx',
                'password' => 'caja123',
                'role' => User::ROLE_CAJA,
            ],
        ];

        foreach ($users as $user) {
            User::query()->updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => Hash::make($user['password']),
                    'role' => $user['role'],
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
