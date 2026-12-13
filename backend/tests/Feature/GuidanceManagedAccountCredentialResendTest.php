<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuidanceManagedAccountCredentialResendTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_can_update_teacher_and_assistant_emails(): void
    {
        Mail::shouldReceive('send')->twice();

        $guidance = User::factory()->create(['role' => 'guidance']);

        foreach (['teacher', 'guidance_assistant'] as $role) {
            $account = User::factory()->create([
                'role' => $role,
                'email' => "{$role}@example.test",
            ]);

            $this->actingAs($guidance)
                ->postJson(
                    '/api/guidance/accounts/'.IdHasher::encode($account->id).'/resend',
                    ['email' => "updated-{$role}@example.test"]
                )
                ->assertOk()
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.email', "updated-{$role}@example.test")
                ->assertJsonPath('data.accountUpdated', true);

            $this->assertDatabaseHas('users', [
                'id' => $account->id,
                'email' => "updated-{$role}@example.test",
                'must_change_password' => true,
            ]);
        }
    }

    public function test_guidance_can_update_parent_email_through_managed_account_action(): void
    {
        Mail::shouldReceive('send')->once();

        $guidance = User::factory()->create(['role' => 'guidance']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'old.parent@example.test',
        ]);
        $student = Student::create([
            'student_id' => 'LRN-MANAGED-PARENT',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
        ]);
        $parent->children()->attach($student->id);

        $this->actingAs($guidance)
            ->postJson(
                '/api/guidance/accounts/'.IdHasher::encode($parent->id).'/resend',
                [
                    'email' => 'updated.parent@example.test',
                    'student_lrn' => $student->student_id,
                ]
            )
            ->assertOk()
            ->assertJsonPath('data.role', 'parent')
            ->assertJsonPath('data.email', 'updated.parent@example.test')
            ->assertJsonPath('data.student.lrn', 'LRN-MANAGED-PARENT');
    }

    public function test_guidance_assistant_cannot_update_managed_account_emails(): void
    {
        $guidanceAssistant = User::factory()->create([
            'role' => 'guidance_assistant',
        ]);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($guidanceAssistant)
            ->postJson(
                '/api/guidance/accounts/'.IdHasher::encode($teacher->id).'/resend',
                ['email' => 'updated.teacher@example.test']
            )
            ->assertForbidden();
    }
}
