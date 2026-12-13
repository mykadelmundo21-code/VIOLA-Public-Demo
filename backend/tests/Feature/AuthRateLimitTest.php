<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_is_rate_limited_by_ip_and_account(): void
    {
        $credentials = [
            'email' => 'login-limit@example.test',
            'password' => 'incorrect-password',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', $credentials)
                ->assertUnauthorized();
        }

        $this->postJson('/api/login', $credentials)
            ->assertTooManyRequests();
    }

    public function test_password_reset_requests_are_limited_per_email(): void
    {
        Mail::fake();
        User::factory()->create([
            'email' => 'reset-limit@example.test',
            'role' => 'guidance',
        ]);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/forgot-password', [
                'email' => 'reset-limit@example.test',
            ])->assertOk();
        }

        $this->postJson('/api/forgot-password', [
            'email' => 'reset-limit@example.test',
        ])->assertTooManyRequests();
    }

    public function test_password_reset_locks_after_five_incorrect_codes(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'incorrect-code@example.test',
            'role' => 'guidance',
        ]);

        DB::table('password_reset_codes')->insert([
            'email' => $user->email,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'email' => $user->email,
            'code' => '000000',
            'password' => 'new-secure-password1',
            'password_confirmation' => 'new-secure-password1',
        ];

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/reset-password', $payload)
                ->assertUnprocessable()
                ->assertJsonPath('message', 'The reset code is incorrect.');
        }

        $this->postJson('/api/reset-password', $payload)
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Too many incorrect reset codes. Please request a new code.');

        $this->assertFalse(Hash::check('new-secure-password1', $user->fresh()->password));
        $this->assertDatabaseHas('password_reset_codes', [
            'email' => $user->email,
            'attempts' => 5,
        ]);

        $this->postJson('/api/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        $this->assertDatabaseHas('password_reset_codes', [
            'email' => $user->email,
            'attempts' => 0,
        ]);

        $this->postJson('/api/reset-password', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The reset code is incorrect.');
    }
}
