<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuidanceParentCredentialResendTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_can_resend_parent_credentials_using_hashed_account_id(): void
    {
        Mail::shouldReceive('send')->once();

        $guidance = User::factory()->create(['role' => 'guidance']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'old.parent@example.test',
        ]);
        $student = Student::create([
            'student_id' => 'LRN-PARENT-RESEND',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
        ]);
        $parent->children()->attach($student->id);
        $parentId = IdHasher::encode($parent->id);

        $this->actingAs($guidance)
            ->postJson("/api/guidance/accounts/parent/{$parentId}/resend", [
                'email' => 'updated.parent@example.test',
                'student_lrn' => $student->student_id,
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'updated.parent@example.test')
            ->assertJsonPath('data.emailSent', true)
            ->assertJsonPath('data.accountUpdated', true);

        $this->assertDatabaseHas('users', [
            'id' => $parent->id,
            'email' => 'updated.parent@example.test',
            'role' => 'parent',
            'must_change_password' => true,
        ]);
    }

    public function test_teacher_cannot_resend_parent_credentials(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($teacher)
            ->postJson('/api/guidance/accounts/parent/'.IdHasher::encode($parent->id).'/resend', [
                'email' => 'updated.parent@example.test',
                'student_lrn' => 'LRN-UNUSED',
            ])
            ->assertForbidden();
    }
}
