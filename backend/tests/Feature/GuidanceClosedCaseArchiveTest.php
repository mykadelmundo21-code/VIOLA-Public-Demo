<?php

namespace Tests\Feature;

use App\Events\UserNotification;
use App\Models\Intervention;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuidanceClosedCaseArchiveTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_closed_cases_leave_guidance_active_lists_and_are_available_in_archive(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();

        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-CLOSED-001',
            'first_name' => 'Case',
            'middle_name' => null,
            'last_name' => 'Student',
            'email' => null,
            'contact' => null,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2025-2026',
            'status' => 'inactive',
            'teacher_id' => null,
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'inactive',
        ]);
        $type = ViolationType::create([
            'name' => 'Disruptive Behavior',
            'category' => 'Behavior',
            'is_active' => true,
        ]);
        $completedViolation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now()->subDay(),
            'description' => 'Completed case.',
            'status' => 'under_review',
        ]);
        $openViolation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'Open case.',
            'status' => 'under_review',
        ]);
        $completedIntervention = Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $completedViolation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Counseling',
            'start_date' => now()->subDay()->toDateString(),
            'status' => 'active',
        ]);
        Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $openViolation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Follow-up',
            'start_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->actingAs($guidance)
            ->putJson(
                '/api/guidance/interventions/'.
                IdHasher::encode($completedIntervention->id),
                [
                    'intervention_type' => 'Counseling',
                    'start_date' => now()->subDay()->toDateString(),
                    'status' => 'completed',
                ]
            )
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Intervention completed and case closed successfully.'
            );

        $this->assertDatabaseHas('violations', [
            'id' => $completedViolation->id,
            'status' => 'closed',
        ]);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('total_violations', 2)
            ->assertJsonPath('data.0.status', 'under_review');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations?include_closed=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('total_violations', 2)
            ->assertJsonPath('data.0.status', 'under_review')
            ->assertJsonPath('data.1.status', 'closed');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/interventions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'active');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/interventions?include_completed=1&include_closed=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/archive?view=closed-cases')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', IdHasher::encode($completedViolation->id))
            ->assertJsonPath('data.0.studentId', IdHasher::encode($student->id))
            ->assertJsonPath('data.0.schoolYear', '2025-2026')
            ->assertJsonPath('data.0.status', 'closed')
            ->assertJsonPath('data.0.interventionStatus', 'completed');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/archive?school_year=2025-2026')
            ->assertOk()
            ->assertJsonPath('data.0.violationCount', 2);

        $this->actingAs($guidance)
            ->getJson(
                '/api/guidance/archive/'.IdHasher::encode($student->id).
                '?school_year=2025-2026'
            )
            ->assertOk()
            ->assertJsonCount(2, 'data.violations')
            ->assertJsonCount(2, 'data.interventions');
    }
}
