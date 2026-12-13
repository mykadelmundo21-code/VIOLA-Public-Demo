<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeEnforcementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_temporary_password_user_cannot_access_protected_api_until_password_changes(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('temporary-password'),
            'must_change_password' => true,
        ]);
        $token = $user->createToken('password-change-test')->plainTextToken;
        $otherToken = $user->createToken('other-session')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/guidance/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);

        $this->withToken($token)
            ->postJson('/api/change-password', [
                'current_password' => 'temporary-password',
                'password' => 'new-secure-password1',
                'password_confirmation' => 'new-secure-password1',
            ])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', false);

        $this->assertTrue(Hash::check(
            'new-secure-password1',
            $user->fresh()->password,
        ));
        $this->assertFalse(Hash::check(
            'temporary-password',
            $user->fresh()->password,
        ));
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/guidance/dashboard')
            ->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->getJson('/api/guidance/dashboard')
            ->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'temporary-password',
        ])->assertUnauthorized();

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'new-secure-password1',
        ])->assertOk();

        $this->withToken($login->json('token'))
            ->getJson('/api/guidance/dashboard')
            ->assertOk();
    }

    public function test_temporary_password_user_can_log_out_without_changing_password(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'must_change_password' => true,
        ]);
        $token = $user->createToken('password-change-test')->plainTextToken;
        $otherToken = $user->createToken('other-session')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'name' => 'password-change-test',
            'tokenable_id' => $user->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'name' => 'other-session',
            'tokenable_id' => $user->id,
        ]);

        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->getJson('/api/me')
            ->assertOk();
    }

    public function test_password_change_rejects_passwords_missing_complexity_requirements(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'password' => Hash::make('temporary-password'),
        ]);
        $token = $user->createToken('password-change-test')->plainTextToken;

        foreach (['Password!', 'Password1', 'Ab1!'] as $password) {
            $this->withToken($token)
                ->postJson('/api/change-password', [
                    'current_password' => 'temporary-password',
                    'password' => $password,
                    'password_confirmation' => $password,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }

        $this->assertTrue(Hash::check(
            'temporary-password',
            $user->fresh()->password,
        ));
    }

    public function test_user_who_has_changed_password_can_access_protected_api(): void
    {
        $user = User::factory()->create([
            'role' => 'guidance',
            'must_change_password' => false,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/guidance/dashboard')
            ->assertOk();
    }
}
