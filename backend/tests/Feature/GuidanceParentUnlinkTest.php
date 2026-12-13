<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GuidanceParentUnlinkTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_head_can_unlink_parent_from_one_student_only(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudent('LRN-UNLINK');
        $otherStudent = $this->makeStudent('LRN-OTHER-CHILD');
        $parent->children()->attach($student->id);
        $parent->children()->attach($otherStudent->id);

        $this->actingAs($guidance)
            ->deleteJson(
                '/api/guidance/students/'.IdHasher::encode($student->id).
                '/parents/'.IdHasher::encode($parent->id)
            )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Parent account unlinked from this student. The account and its other student links were kept.'
            );

        $this->assertDatabaseMissing('parent_students', [
            'student_id' => $student->id,
            'parent_id' => $parent->id,
        ]);
        $this->assertDatabaseHas('parent_students', [
            'student_id' => $otherStudent->id,
            'parent_id' => $parent->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $parent->id,
            'role' => 'parent',
            'is_active' => true,
        ]);
    }

    public function test_guidance_assistant_cannot_unlink_parent_accounts(): void
    {
        $guidanceAssistant = User::factory()->create([
            'role' => 'guidance_assistant',
        ]);
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudent('LRN-UNLINK-AUTH');
        $parent->children()->attach($student->id);

        $this->actingAs($guidanceAssistant)
            ->deleteJson(
                '/api/guidance/students/'.IdHasher::encode($student->id).
                '/parents/'.IdHasher::encode($parent->id)
            )
            ->assertForbidden();

        $this->assertDatabaseHas('parent_students', [
            'student_id' => $student->id,
            'parent_id' => $parent->id,
        ]);
    }

    private function makeStudent(string $studentId): Student
    {
        return Student::create([
            'student_id' => $studentId,
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
        ]);
    }
}
