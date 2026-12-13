<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TokenExpirationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_issues_standard_token_with_a_24_hour_expiration(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('secure-password'),
        ]);
        $issuedAt = now()->startOfSecond();
        $this->travelTo($issuedAt);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secure-password',
        ])->assertOk();

        $expiresAt = $issuedAt->copy()->addHours(24);
        $response->assertJsonPath('token_expires_at', $expiresAt->toISOString());

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'viola-web',
            'expires_at' => $expiresAt->toDateTimeString(),
        ]);

        $token = $response->json('token');
        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->travelTo($expiresAt->copy()->addSecond());
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_remember_me_issues_token_with_a_30_day_expiration(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('secure-password'),
        ]);
        $issuedAt = now()->startOfSecond();
        $this->travelTo($issuedAt);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secure-password',
            'remember' => true,
        ])->assertOk();

        $expiresAt = $issuedAt->copy()->addDays(30);
        $response->assertJsonPath('token_expires_at', $expiresAt->toISOString());

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'viola-web-remembered',
            'expires_at' => $expiresAt->toDateTimeString(),
        ]);

        $token = $response->json('token');
        $this->travelTo($issuedAt->copy()->addDays(1));
        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->travelTo($expiresAt->copy()->addSecond());
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_login_rejects_a_non_boolean_remember_value(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('secure-password'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secure-password',
            'remember' => 'forever',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('remember');
    }

    public function test_password_reset_revokes_all_active_tokens(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('old-password'),
        ]);
        $token = $user->createToken('current-session')->plainTextToken;
        $otherToken = $user->createToken('other-session')->plainTextToken;

        DB::table('password_reset_codes')->insert([
            'email' => $user->email,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'code' => '123456',
            'password' => 'new-secure-password1',
            'password_confirmation' => 'new-secure-password1',
        ])->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($otherToken)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_password_reset_rejects_passwords_missing_complexity_requirements(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
        ]);

        DB::table('password_reset_codes')->insert([
            'email' => $user->email,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['Password!', 'Password1', 'Ab1!'] as $password) {
            $this->postJson('/api/reset-password', [
                'email' => $user->email,
                'code' => '123456',
                'password' => $password,
                'password_confirmation' => $password,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }

        $this->assertDatabaseHas('password_reset_codes', [
            'email' => $user->email,
            'attempts' => 0,
        ]);
    }
}
