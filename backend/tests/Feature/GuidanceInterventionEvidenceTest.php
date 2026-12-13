<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationEvidence;
use App\Models\ViolationType;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuidanceInterventionEvidenceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guidance_can_add_and_review_investigation_evidence_for_a_case(): void
    {
        Storage::fake('local');

        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'STU-INVESTIGATION-EVIDENCE',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'status' => 'active',
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);
        $type = ViolationType::create([
            'name' => 'Test Violation',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $initialEvidencePath = UploadedFile::fake()
            ->image('initial-evidence.jpg')
            ->store('violation-evidence', 'local');
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'A coherent incident report for testing.',
            'evidence_path' => $initialEvidencePath,
            'status' => 'under_review',
        ]);
        Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $violation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Counseling',
            'start_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $violationId = IdHasher::encode($violation->id);
        $response = $this->actingAs($guidance)->post(
            "/api/guidance/violations/{$violationId}/evidence",
            ['evidence' => UploadedFile::fake()->image('investigation-evidence.png')],
            ['Accept' => 'application/json']
        );

        $response->assertCreated()
            ->assertJsonPath('data.source', 'investigation');

        $evidenceId = $response->json('data.id');
        $investigationEvidence = ViolationEvidence::where(
            'violation_id',
            $violation->id
        )->firstOrFail();
        Storage::disk('local')->assertExists($investigationEvidence->path);

        $this->actingAs($guidance)
            ->getJson("/api/guidance/violations/{$violationId}/evidence")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.source', 'report')
            ->assertJsonPath('data.1.source', 'investigation');

        $this->actingAs($guidance)
            ->get("/api/guidance/violations/{$violationId}/evidence/{$evidenceId}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_investigation_evidence_cannot_be_added_without_an_active_intervention(): void
    {
        Storage::fake('local');

        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'STU-NO-INTERVENTION-EVIDENCE',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'status' => 'active',
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);
        $type = ViolationType::create([
            'name' => 'Test Violation',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'A coherent incident report for testing.',
            'status' => 'under_review',
        ]);

        $this->actingAs($guidance)
            ->post(
                '/api/guidance/violations/'.IdHasher::encode($violation->id).'/evidence',
                ['evidence' => UploadedFile::fake()->image('late-evidence.jpg')],
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Investigation evidence can only be added to an active case with an intervention.'
            );
    }

    public function test_intervention_can_be_created_with_private_evidence(): void
    {
        Storage::fake('local');

        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'STU-CREATE-INTERVENTION-EVIDENCE',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'status' => 'active',
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);
        $type = ViolationType::create([
            'name' => 'Test Violation',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'A coherent incident report for testing.',
            'status' => 'under_review',
        ]);

        $response = $this->actingAs($guidance)->post(
            '/api/guidance/interventions',
            [
                'enrollment_id' => IdHasher::encode($enrollment->id),
                'violation_id' => IdHasher::encode($violation->id),
                'intervention_type' => 'Counseling',
                'reason' => 'Discussed support options.',
                'start_date' => now()->toDateString(),
                'status' => 'scheduled',
                'evidence' => UploadedFile::fake()->image('intervention-evidence.png'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();
        $evidence = ViolationEvidence::where('violation_id', $violation->id)
            ->firstOrFail();
        Storage::disk('local')->assertExists($evidence->path);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations/'.IdHasher::encode($violation->id).'/evidence')
            ->assertOk()
            ->assertJsonPath('data.0.source', 'investigation');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/interventions/'.IdHasher::encode($response->json('data.id')).'/history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.oldValues', null)
            ->assertJsonPath('data.0.newValues.intervention_type', 'Counseling');
    }

    public function test_intervention_updates_are_saved_in_history(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'STU-INTERVENTION-HISTORY',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'status' => 'active',
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);
        $type = ViolationType::create([
            'name' => 'Test Violation',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'A coherent incident report for testing.',
            'status' => 'under_review',
        ]);
        $intervention = Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $violation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Counseling',
            'reason' => 'Initial reason.',
            'start_date' => now()->toDateString(),
            'status' => 'scheduled',
        ]);
        $interventionId = IdHasher::encode($intervention->id);

        $this->actingAs($guidance)
            ->putJson("/api/guidance/interventions/{$interventionId}", [
                'intervention_type' => 'Counseling',
                'reason' => 'Updated reason.',
                'start_date' => now()->toDateString(),
                'follow_up_date' => null,
                'status' => 'active',
                'notes' => 'Follow-up discussion completed.',
            ])
            ->assertOk();

        $this->actingAs($guidance)
            ->getJson("/api/guidance/interventions/{$interventionId}/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.oldValues.reason', 'Initial reason.')
            ->assertJsonPath('data.0.newValues.reason', 'Updated reason.');
    }
}
