<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GuidanceAssessmentSuggestionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_suggestion_uses_violation_type_even_for_a_single_record(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-SUGGESTION-001',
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
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Repeated Tardiness',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'Repeated tardiness reported.',
            'status' => 'reported',
        ]);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/assessment-suggestions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.violationCount', 1)
            ->assertJsonPath('data.0.suggestedInterventionType', 'Counseling')
            ->assertJsonPath('data.0.suggestionBasis', 'handbook')
            ->assertJsonPath(
                'data.0.reason',
                'Counseling may help identify factors contributing to repeated tardiness or absences and plan support. Confirm prior teacher interventions before considering this suggestion.'
            );

        $this->actingAs($guidance)
            ->getJson('/api/guidance/dashboard')
            ->assertOk()
            ->assertJsonPath('data.pending_assessments', 1);

        $this->actingAs($guidance)
            ->getJson(
                '/api/guidance/assessment-suggestions/'.
                IdHasher::encode($violation->id).'/review'
            )
            ->assertOk()
            ->assertJsonPath('data.violationCount', 1)
            ->assertJsonPath('data.suggestedInterventionType', 'Counseling')
            ->assertJsonPath('data.suggestionBasis', 'handbook');
    }

    public function test_review_orders_handbook_violation_levels_from_highest_to_lowest(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $schoolYear = StudentEnrollment::currentSchoolYear();
        $student = Student::create([
            'student_id' => 'LRN-SUGGESTION-002',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => $schoolYear,
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'active',
        ]);

        $violationIds = [];
        foreach ([
            ['name' => 'Disruptive Behavior', 'category' => 'First Level'],
            ['name' => 'Theft or Stealing', 'category' => 'Second Level'],
            ['name' => 'Hazing', 'category' => 'Third Level'],
        ] as $index => $attributes) {
            $type = ViolationType::create($attributes + ['is_active' => true]);
            $violation = Violation::create([
                'student_id' => $student->id,
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $type->id,
                'reported_by' => $guidance->id,
                'incident_at' => now()->subHours($index),
                'description' => $attributes['name'],
                'status' => 'reported',
            ]);
            $violationIds[] = $violation->id;
        }

        $this->actingAs($guidance)
            ->getJson(
                '/api/guidance/assessment-suggestions/'.
                IdHasher::encode($violationIds[0]).'/review'
            )
            ->assertOk()
            ->assertJsonPath('data.violations.0.category', 'Third Level')
            ->assertJsonPath('data.violations.1.category', 'Second Level')
            ->assertJsonPath('data.violations.2.category', 'First Level');
    }

    public function test_other_violation_details_are_used_for_assessment_suggestions(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-SUGGESTION-OTHER',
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
            'status' => 'active',
        ]);
        $otherType = ViolationType::create([
            'name' => 'Others',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $otherType->id,
            'other_violation' => 'Cutting class',
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'The learner left class without permission.',
            'status' => 'reported',
        ]);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/assessment-suggestions')
            ->assertOk()
            ->assertJsonPath('data.0.violationType', 'Cutting class')
            ->assertJsonPath('data.0.suggestedInterventionType', 'Counseling');

        $this->actingAs($guidance)
            ->getJson(
                '/api/guidance/assessment-suggestions/'.
                IdHasher::encode($violation->id).'/review'
            )
            ->assertOk()
            ->assertJsonPath('data.currentViolation.violationType', 'Cutting class')
            ->assertJsonPath('data.suggestedInterventionType', 'Counseling');
    }

    public function test_repeated_low_level_violations_suggest_behavioral_monitoring(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-SUGGESTION-REPEATED',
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
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Disruptive Behavior or Pranks',
            'category' => 'First Level',
            'is_active' => true,
        ]);

        $violationIds = [];
        foreach ([now()->subDay(), now()] as $incidentAt) {
            $violation = Violation::create([
                'student_id' => $student->id,
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'reported_by' => $guidance->id,
                'incident_at' => $incidentAt,
                'description' => 'Disruptive classroom behavior was reported.',
                'status' => 'reported',
            ]);
            $violationIds[] = $violation->id;
        }

        $this->actingAs($guidance)
            ->getJson('/api/guidance/assessment-suggestions')
            ->assertOk()
            ->assertJsonPath('data.0.violationCount', 2)
            ->assertJsonPath('data.0.suggestedInterventionType', 'Behavioral Monitoring');

        $this->actingAs($guidance)
            ->getJson(
                '/api/guidance/assessment-suggestions/'.
                IdHasher::encode($violationIds[1]).'/review'
            )
            ->assertOk()
            ->assertJsonPath('data.suggestedInterventionType', 'Behavioral Monitoring');
    }
}
