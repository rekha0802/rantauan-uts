<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AkunDemoSeeder extends Seeder
{
    public function run(): void
    {
        $akun = [
            ['admin', 'admin@rantauan.test', 'Admin Rantauan'],
            ['kasir', 'kasir@rantauan.test', 'Kasir Rantauan'],
        ];

        foreach ($akun as [$role, $email, $name]) {
            $password = config('demo.'.$role.'_password');

            if (! is_string($password) || strlen($password) < 6) {
                throw new \RuntimeException('Password demo '.$role.' belum dikonfigurasi dengan benar.');
            }
        }

        foreach ($akun as [$role, $email, $name]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'username' => $role,
                    'password' => config('demo.'.$role.'_password'),
                    'role' => $role,
                ]
            );
        }
    }
}
