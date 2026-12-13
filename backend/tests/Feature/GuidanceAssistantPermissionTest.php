<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GuidanceAssistantPermissionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_assistant_can_access_dashboard_and_students(): void
    {
        $assistant = User::factory()->create(['role' => 'guidance_assistant']);

        $responseDashboard = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/guidance/dashboard');

        $responseDashboard->assertStatus(200);

        $responseStudents = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/guidance/students');

        $responseStudents->assertStatus(200);
    }

    public function test_teacher_and_parent_cannot_access_guidance_dashboard(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/guidance/dashboard')
            ->assertForbidden();

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/guidance/dashboard')
            ->assertForbidden();
    }

    public function test_guidance_assistant_is_forbidden_from_accounts_management(): void
    {
        $assistant = User::factory()->create(['role' => 'guidance_assistant']);

        $response = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/guidance/accounts/check-email?email=test@viola.edu');

        $response->assertStatus(403);
    }

    public function test_guidance_assistant_is_forbidden_from_archive_history(): void
    {
        $assistant = User::factory()->create(['role' => 'guidance_assistant']);

        $response = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/guidance/archive');

        $response->assertStatus(403);
    }

    public function test_guidance_head_can_create_guidance_assistant_and_head_accounts(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $head = User::factory()->create(['role' => 'guidance']);

        $responseAssistant = $this->actingAs($head, 'sanctum')
            ->postJson('/api/guidance/accounts/guidance', [
                'name' => 'New Assistant',
                'email' => 'new.assistant@viola.edu',
                'phone' => '09171234567',
                'role' => 'guidance_assistant',
            ]);

        $responseAssistant->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'new.assistant@viola.edu',
            'role' => 'guidance_assistant',
        ]);

        $responseHead = $this->actingAs($head, 'sanctum')
            ->postJson('/api/guidance/accounts/guidance', [
                'name' => 'Second Head',
                'email' => 'second.head@viola.edu',
                'phone' => '09177654321',
                'role' => 'guidance',
            ]);

        $responseHead->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'second.head@viola.edu',
            'role' => 'guidance',
        ]);
    }
}
