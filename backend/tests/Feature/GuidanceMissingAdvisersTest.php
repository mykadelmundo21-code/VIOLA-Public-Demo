<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GuidanceMissingAdvisersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_can_view_active_teachers_without_current_active_enrollments(): void
    {
        config(['app.current_school_year' => '2026-2027']);

        $guidance = User::factory()->create(['role' => 'guidance']);
        $withCurrentStudents = User::factory()->create([
            'role' => 'teacher',
            'name' => 'Teacher With Students',
        ]);
        $withInactiveEnrollment = User::factory()->create([
            'role' => 'teacher',
            'name' => 'Teacher With Inactive Enrollment',
        ]);
        $withPreviousYearStudents = User::factory()->create([
            'role' => 'teacher',
            'name' => 'Teacher With Previous Year Students',
        ]);
        $deactivatedTeacher = User::factory()->create([
            'role' => 'teacher',
            'is_active' => false,
            'name' => 'Deactivated Teacher',
        ]);

        $this->createEnrollment($withCurrentStudents, '2026-2027', 'active');
        $this->createEnrollment($withInactiveEnrollment, '2026-2027', 'inactive');
        $this->createEnrollment($withPreviousYearStudents, '2025-2026', 'active');

        $response = $this->actingAs($guidance, 'sanctum')
            ->getJson('/api/guidance/students/missing-advisers');

        $response->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('current_school_year', '2026-2027')
            ->assertJsonFragment(['name' => 'Teacher With Inactive Enrollment'])
            ->assertJsonFragment(['name' => 'Teacher With Previous Year Students'])
            ->assertJsonMissing(['name' => 'Teacher With Students'])
            ->assertJsonMissing(['name' => 'Deactivated Teacher']);
    }

    public function test_non_guidance_users_cannot_view_missing_advisers(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/guidance/students/missing-advisers')
            ->assertForbidden();
    }

    public function test_guidance_assistant_can_view_missing_advisers(): void
    {
        $assistant = User::factory()->create(['role' => 'guidance_assistant']);

        $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/guidance/students/missing-advisers')
            ->assertOk()
            ->assertJsonPath('count', 0);
    }

    private function createEnrollment(User $teacher, string $schoolYear, string $status): void
    {
        $student = Student::create([
            'student_id' => 'LRN-'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => $schoolYear,
            'status' => $status,
            'teacher_id' => $teacher->id,
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => $status,
        ]);
    }
}
