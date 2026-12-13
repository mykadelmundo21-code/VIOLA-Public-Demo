<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_head_can_list_active_accounts_and_deactivate_an_account(): void
    {
        $guidanceHead = User::factory()->create(['role' => 'guidance']);
        $account = User::factory()->create(['role' => 'teacher']);
        $account->createToken('test-token');

        $this->actingAs($guidanceHead, 'sanctum')
            ->getJson('/api/guidance/accounts/active')
            ->assertOk()
            ->assertJsonFragment([
                'id' => IdHasher::encode($account->id),
                'name' => $account->name,
                'email' => $account->email,
                'role' => 'teacher',
            ]);

        $this->actingAs($guidanceHead, 'sanctum')
            ->deleteJson('/api/guidance/accounts/'.IdHasher::encode($account->id))
            ->assertOk()
            ->assertJsonPath('message', 'Account deactivated. It will be permanently deleted after 30 days.');

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'is_active' => false,
        ]);
        $this->assertNotNull($account->fresh()->deactivated_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->actingAs($guidanceHead, 'sanctum')
            ->getJson('/api/guidance/accounts/active')
            ->assertOk()
            ->assertJsonMissing([
                'id' => IdHasher::encode($account->id),
            ]);
    }

    public function test_guidance_assistant_cannot_manage_accounts_and_guidance_head_cannot_deactivate_self(): void
    {
        $guidanceAssistant = User::factory()->create(['role' => 'guidance_assistant']);

        $this->actingAs($guidanceAssistant, 'sanctum')
            ->getJson('/api/guidance/accounts/active')
            ->assertForbidden();

        $guidanceHead = User::factory()->create(['role' => 'guidance']);

        $this->actingAs($guidanceHead, 'sanctum')
            ->deleteJson('/api/guidance/accounts/'.IdHasher::encode($guidanceHead->id))
            ->assertUnprocessable();

        $this->assertDatabaseHas('users', [
            'id' => $guidanceHead->id,
            'is_active' => true,
        ]);
    }

    public function test_deactivated_accounts_cannot_log_in(): void
    {
        $account = User::factory()->create([
            'role' => 'teacher',
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $this->postJson('/api/login', [
            'email' => $account->email,
            'password' => 'password',
        ])->assertUnauthorized();
    }

    public function test_purge_command_deletes_only_accounts_deactivated_for_30_days(): void
    {
        $expiredAccount = User::factory()->create([
            'role' => 'teacher',
            'is_active' => false,
            'deactivated_at' => now()->subDays(31),
        ]);
        $recentAccount = User::factory()->create([
            'role' => 'parent',
            'is_active' => false,
            'deactivated_at' => now()->subDays(29),
        ]);

        $this->artisan('accounts:purge-deactivated')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $expiredAccount->id]);
        $this->assertDatabaseHas('users', ['id' => $recentAccount->id]);
    }
}
