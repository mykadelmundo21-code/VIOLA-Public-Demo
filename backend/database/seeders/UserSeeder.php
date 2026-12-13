<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            'guidance' => 'Guidance Administrator',
            'teacher' => 'Demo Teacher',
            'parent' => 'Demo Parent',
        ];

        foreach ($accounts as $role => $name) {
            $email = config("demo.accounts.{$role}.email");
            $password = config("demo.accounts.{$role}.password");

            if (blank($email) && blank($password)) {
                continue;
            }

            if (
                ! is_string($email)
                || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
                || ! is_string($password)
                || trim($password) === ''
            ) {
                $environmentPrefix = 'DEMO_'.strtoupper($role);

                throw new RuntimeException(
                    "{$environmentPrefix}_EMAIL and {$environmentPrefix}_PASSWORD must both be valid and non-empty to seed the demo {$role} account."
                );
            }

            User::firstOrCreate(
                ['email' => strtolower(trim($email))],
                [
                    'name' => $name,
                    'password' => $password,
                    'role' => $role,
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
