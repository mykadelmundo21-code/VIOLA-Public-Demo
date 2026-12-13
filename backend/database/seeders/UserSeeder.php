<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('demo.guidance_email');
        $password = config('demo.guidance_password');

        if ($email === null && $password === null) {
            return;
        }

        if (
            ! is_string($email)
            || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
            || ! is_string($password)
            || trim($password) === ''
        ) {
            throw new RuntimeException(
                'DEMO_GUIDANCE_EMAIL and DEMO_GUIDANCE_PASSWORD must both be valid and non-empty to seed the demo Guidance account.'
            );
        }

        User::firstOrCreate(
            ['email' => strtolower(trim($email))],
            [
                'name' => 'Guidance Administrator',
                'password' => $password,
                'role' => 'guidance',
                'email_verified_at' => now(),
            ]
        );
    }
}
