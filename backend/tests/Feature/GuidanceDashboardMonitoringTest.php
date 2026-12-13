<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GuidanceDashboardMonitoringTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_counters_reflect_monitoring_records(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'LRN-DASHBOARD',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);
        $reportedViolation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $teacher->id,
            'incident_at' => now(),
            'description' => 'First report.',
            'status' => 'reported',
        ]);
        $underReviewViolation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $teacher->id,
            'incident_at' => now()->subHour(),
            'description' => 'Second report.',
            'status' => 'under_review',
        ]);
        $otherViolationType = ViolationType::create([
            'name' => 'Others',
            'category' => 'Other',
            'is_active' => true,
        ]);
        Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $otherViolationType->id,
            'reported_by' => $teacher->id,
            'incident_at' => now()->subDays(2),
            'other_violation' => 'Cutting class',
            'description' => 'Closed report.',
            'status' => 'closed',
        ]);

        Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $underReviewViolation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Counseling',
            'start_date' => now()->toDateString(),
            'follow_up_date' => now()->subDay()->toDateString(),
            'status' => 'active',
        ]);
        Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $reportedViolation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Follow-up',
            'start_date' => now()->toDateString(),
            'follow_up_date' => now()->addDay()->toDateString(),
            'status' => 'scheduled',
        ]);
        $this->actingAs($guidance)
            ->getJson('/api/guidance/interventions')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_students', 1)
            ->assertJsonPath('data.active_violations', 2)
            ->assertJsonPath('data.pending_reviews', 1)
            ->assertJsonPath('data.pending_assessments', 1)
            ->assertJsonPath('data.total_interventions', 2)
            ->assertJsonPath('data.followups', 1)
            ->assertJsonPath('data.violation_distribution.0.category', 'Bullying')
            ->assertJsonPath('data.violation_distribution.0.count', 2)
            ->assertJsonPath('data.violation_distribution.0.violations.0.name', 'Cyber-Bullying')
            ->assertJsonPath('data.violation_distribution.0.violations.0.count', 2)
            ->assertJsonPath('data.violation_distribution.1.category', 'Other')
            ->assertJsonPath('data.violation_distribution.1.count', 1)
            ->assertJsonPath('data.violation_distribution.1.violations.0.name', 'Cutting class')
            ->assertJsonPath('data.violation_distribution.1.violations.0.count', 1);
    }

    public function test_dashboard_monthly_activity_labels_month_and_year_for_current_calendar_year(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'LRN-MONTHLY',
            'first_name' => 'Monthly',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Others',
            'category' => 'Other',
            'is_active' => true,
        ]);

        foreach ([
            now()->copy()->startOfMonth()->subMonths(9)->addDays(2),
            now()->copy()->startOfYear()->subDay(),
        ] as $incidentAt) {
            Violation::create([
                'student_id' => $student->id,
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'reported_by' => $teacher->id,
                'incident_at' => $incidentAt,
                'other_violation' => 'Skipping class',
                'description' => 'Monthly report.',
                'status' => 'reported',
            ]);
        }

        $monthlyActivity = $this->actingAs($guidance)
            ->getJson('/api/guidance/dashboard')
            ->assertOk()
            ->json('data.monthly_activity');

        $this->assertCount(1, $monthlyActivity);
        $this->assertSame(
            now()->copy()->startOfMonth()->subMonths(9)->format('F Y'),
            $monthlyActivity[0]['month']
        );
        $this->assertSame(1, $monthlyActivity[0]['count']);
        $this->assertSame('Skipping class', $monthlyActivity[0]['violations'][0]['name']);
        $this->assertSame(1, $monthlyActivity[0]['violations'][0]['count']);
    }
}
