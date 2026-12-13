<?php

namespace Tests\Feature;

use App\Events\UserNotification;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Services\IdHasher;
use Database\Seeders\ViolationListSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GuidanceReportViolationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_violation_list_seeder_syncs_the_handbook_catalog_idempotently(): void
    {
        ViolationType::create([
            'name' => 'Bullying',
            'category' => 'Major',
            'is_active' => true,
        ]);
        ViolationType::create([
            'name' => 'Cutting Classes',
            'category' => 'Minor',
            'is_active' => true,
        ]);

        $seeder = app(ViolationListSeeder::class);
        $seeder->run();
        $seeder->run();

        $this->assertDatabaseHas('violation_types', [
            'name' => 'Others',
            'category' => 'Other',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Sharing Fake News or False Information',
            'category' => 'First Level',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Hazing',
            'category' => 'Third Level',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Improper or Incomplete School Uniform',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Failure to Wear Student ID and Official Lanyard',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Tampering With, Switching, or Lending a Student ID',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Repeated Tardiness',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Excessive or Unexcused Absences',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Failure to Follow Absence Requirements',
            'category' => 'School Policy',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Cutting Classes',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('violation_types', [
            'name' => 'Bullying',
            'is_active' => false,
        ]);
        $this->assertSame(1, ViolationType::where('name', 'Others')->count());
    }

    public function test_other_violation_requires_and_saves_a_custom_violation_name(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();

        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'STU-OTHER',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Others',
            'category' => 'Other',
            'is_active' => true,
        ]);

        $report = [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => now()->toDateString(),
            'description' => 'The incident was witnessed in the hallway.',
        ];

        $this->actingAs($teacher)
            ->postJson('/api/teacher/violations', $report)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('other_violation');

        $response = $this->actingAs($teacher)->postJson('/api/teacher/violations', [
            ...$report,
            'other_violation' => 'Unauthorized use of school property',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('violations', [
            'violation_type_id' => $violationType->id,
            'other_violation' => 'Unauthorized use of school property',
            'description' => "Other violation: Unauthorized use of school property\n\nThe incident was witnessed in the hallway.",
        ]);
    }

    public function test_violation_report_rejects_random_letters_in_the_narrative(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'STU-RANDOM-NARRATIVE',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/teacher/violations', [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => now()->toDateString(),
            'description' => 'dgfh ggfnf vhingk',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);

        $guidance = User::factory()->create(['role' => 'guidance']);
        $guidanceResponse = $this->actingAs($guidance)->postJson('/api/guidance/violations', [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => now()->toDateString(),
            'description' => 'dgfh ggfnf vhingk',
        ]);

        $guidanceResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);
        $this->assertDatabaseCount('violations', 0);
    }

    public function test_guidance_can_search_enrolled_students_by_name_or_student_id(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $teacher1 = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Alpha']);
        $teacher2 = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Beta']);
        $schoolYear = StudentEnrollment::currentSchoolYear();

        $student1 = Student::create([
            'student_id' => 'STU-001',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => $schoolYear,
            'email' => 'juan@example.test',
            'contact' => '555-0101',
        ]);

        $student2 = Student::create([
            'student_id' => 'STU-002',
            'first_name' => 'Maria',
            'last_name' => 'Clara',
            'status' => 'active',
            'grade_level' => 'Grade 12',
            'section' => 'HUMSS B',
            'school_year' => $schoolYear,
        ]);

        StudentEnrollment::create([
            'student_id' => $student1->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher1->id,
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'student_id' => $student2->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 12',
            'section' => 'HUMSS B',
            'teacher_id' => $teacher2->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($guidance)
            ->getJson('/api/guidance/violations/students?search=STU-002');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.student_id', 'STU-002');
        $response->assertJsonPath('data.0.teacher_name', 'Teacher Beta');
        $response->assertJsonMissingPath('data.0.email');
        $response->assertJsonMissingPath('data.0.contact');
    }

    public function test_guidance_student_search_requires_at_least_two_characters(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations/students')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations/students?search=%20%20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }

    public function test_violation_type_endpoint_includes_others_for_an_existing_catalog(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        ViolationType::create([
            'name' => 'Cutting Classes',
            'category' => 'Minor',
            'is_active' => true,
        ]);
        app(ViolationListSeeder::class)->run();

        $response = $this->actingAs($guidance)->getJson('/api/guidance/violations/types');

        $response->assertOk();
        $response->assertJsonMissing([
            'name' => 'Cutting Classes',
        ]);
        $response->assertJsonFragment([
            'name' => 'Others',
            'category' => 'Other',
        ]);
        $response->assertJsonFragment([
            'name' => 'Serious Physical Injuries (10 or More Days)',
            'category' => 'Third Level',
        ]);
        $response->assertJsonFragment([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
        ]);
        $response->assertJsonFragment([
            'name' => 'Gender-Based Online Sexual Abuse or Harassment',
            'category' => 'Third Level',
        ]);
        $response->assertJsonFragment([
            'name' => 'Uttering Profanities/Swearwords',
            'requires_evidence' => false,
        ]);
        $response->assertJsonFragment([
            'name' => 'Simple Vandalism (Damage Not More Than PHP 500)',
            'requires_evidence' => false,
        ]);
        $response->assertJsonFragment([
            'name' => 'Sexual Exploitation, Sexual Assault, or Rape',
            'requires_evidence' => false,
        ]);
        $response->assertJsonFragment([
            'name' => 'Alteration or Use of Falsified School Records or Credentials',
            'category' => 'Other',
        ]);
        $this->assertSame(
            'Others',
            collect($response->json('data'))->last()['name']
        );
        $this->assertSame(
            'Libel, Oral Defamation, or Cyber Libel',
            collect($response->json('data'))->slice(-2)->first()['name']
        );
    }

    public function test_evidence_is_optional_and_uploaded_files_remain_private_and_reviewable(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();
        Storage::fake('local');

        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'STU-EVIDENCE',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $seriousInjury = ViolationType::where(
            'name',
            'Serious Physical Injuries (10 or More Days)'
        )->firstOrFail();

        $payload = [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $seriousInjury->id,
            'incident_at' => now()->toDateString(),
            'description' => 'The student sustained a serious injury during a school activity.',
        ];

        $withoutEvidence = $this->actingAs($teacher)
            ->post('/api/teacher/violations', $payload, ['Accept' => 'application/json'])
            ->assertCreated();

        $withoutEvidenceId = IdHasher::decode($withoutEvidence->json('data.id'));
        $this->assertNotNull($withoutEvidenceId);
        $this->assertNull(Violation::findOrFail($withoutEvidenceId)->evidence_path);

        $response = $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            [
                ...$payload,
                'evidence' => UploadedFile::fake()->image('supporting-evidence.png'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();
        $violationId = $response->json('data.id');
        $violation = Violation::where(
            'violation_type_id',
            $seriousInjury->id
        )->latest('id')->firstOrFail();

        $this->assertNotNull($violation->evidence_path);
        Storage::disk('local')->assertExists($violation->evidence_path);

        $evidenceUrl = '/api/violations/'.rawurlencode($violationId).'/evidence';
        $this->actingAs($teacher)
            ->get($evidenceUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $otherTeacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($otherTeacher)
            ->get($evidenceUrl)
            ->assertNotFound();

        $profanity = ViolationType::where(
            'name',
            'Uttering Profanities/Swearwords'
        )->firstOrFail();
        $profanityPayload = [
            ...$payload,
            'violation_type_id' => $profanity->id,
            'description' => 'The student used profanity during the class activity.',
        ];

        $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            [
                ...$profanityPayload,
            ],
            ['Accept' => 'application/json']
        )->assertCreated();

        $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            [
                ...$profanityPayload,
                'evidence' => UploadedFile::fake()->image('profanity-evidence.png'),
            ],
            ['Accept' => 'application/json']
        )->assertCreated();

        $simpleVandalism = ViolationType::where(
            'name',
            'Simple Vandalism (Damage Not More Than PHP 500)'
        )->firstOrFail();
        $vandalismPayload = [
            ...$payload,
            'violation_type_id' => $simpleVandalism->id,
            'description' => 'The student damaged a classroom desk.',
        ];

        $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            $vandalismPayload,
            ['Accept' => 'application/json']
        )->assertCreated();

        $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            [
                ...$vandalismPayload,
                'evidence' => UploadedFile::fake()->image('vandalism-evidence.png'),
            ],
            ['Accept' => 'application/json']
        )->assertCreated();
    }

    public function test_guidance_can_store_direct_violation_with_default_opt_out_and_adviser_not_notified(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();
        Storage::fake('local');

        $guidance = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Santos']);
        $otherGuidance = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Reyes']);
        $advisoryTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Adviser', 'email' => 'adviser@viola.edu']);
        $parent = User::factory()->create(['role' => 'parent', 'name' => 'Parent Dela Cruz', 'email' => 'parent@viola.edu']);
        $schoolYear = StudentEnrollment::currentSchoolYear();

        $student = Student::create([
            'student_id' => 'STU-100',
            'first_name' => 'Pedro',
            'last_name' => 'Penduko',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Diamond',
            'school_year' => $schoolYear,
        ]);
        $student->parents()->attach($parent->id);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 10',
            'section' => 'Diamond',
            'teacher_id' => $advisoryTeacher->id,
            'status' => 'active',
        ]);

        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);

        // Default opt-out (notify_adviser omitted)
        $response = $this->actingAs($guidance)->post(
            '/api/guidance/violations',
            [
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'incident_at' => now()->toDateString(),
                'location' => 'Guidance Office',
                'description' => 'Student walked in to report direct peer harassment.',
                'evidence' => UploadedFile::fake()->image('cyberbullying-evidence.png'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();
        $response->assertJsonPath('data.reportedBy', 'Guidance Office');
        $response->assertJsonPath('data.notifyAdviser', false);

        $this->actingAs($guidance)
            ->getJson('/api/guidance/violations?include_closed=1')
            ->assertOk()
            ->assertJsonPath('current_school_year', $schoolYear)
            ->assertJsonPath('data.0.schoolYear', $schoolYear);

        $this->assertDatabaseHas('violations', [
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $guidance->id,
            'status' => 'reported',
            'location' => 'Guidance Office',
            'notify_adviser' => false,
        ]);

        // Advisory teacher must NOT receive notification (default opt-out)
        Event::assertNotDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id;
        });

        // Other guidance counselor receives notification
        Event::assertDispatched(UserNotification::class, function ($event) use ($otherGuidance) {
            return $event->userId === $otherGuidance->id;
        });

        // Parent receives notification
        Event::assertDispatched(UserNotification::class, function ($event) use ($parent) {
            return $event->userId === $parent->id
                && str_contains($event->message, 'reported directly to the Guidance Office');
        });

        // When guidance updates the status later, adviser must NOT be notified since student opted out
        $violationId = $response->json('data.id');
        $guidanceUpdater = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Bob']);

        $updateResponse = $this->actingAs($guidanceUpdater)->putJson("/api/guidance/violations/{$violationId}", [
            'status' => 'under_review',
        ]);
        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.id', $violationId);

        $this->actingAs($guidanceUpdater)
            ->getJson('/api/guidance/violations/'.$violationId.'/evidence')
            ->assertOk()
            ->assertJsonPath('data.0.source', 'report');

        // Still no notification to advisory teacher
        Event::assertNotDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id;
        });
    }

    public function test_guidance_can_store_direct_violation_with_opt_in_and_adviser_notified(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();

        $guidance = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Santos']);
        $advisoryTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Adviser', 'email' => 'adviser@viola.edu']);
        $parent = User::factory()->create(['role' => 'parent', 'name' => 'Parent Dela Cruz', 'email' => 'parent@viola.edu']);

        $student = Student::create([
            'student_id' => 'STU-101',
            'first_name' => 'Maria',
            'last_name' => 'Makiling',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => '2026-2027',
        ]);
        $student->parents()->attach($parent->id);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $advisoryTeacher->id,
            'status' => 'active',
        ]);

        $violationType = ViolationType::create([
            'name' => 'Vandalism',
            'category' => 'Minor',
            'is_active' => true,
        ]);

        // Student opted in to inform adviser
        $response = $this->actingAs($guidance)->postJson('/api/guidance/violations', [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => now()->toDateString(),
            'location' => 'Guidance Office',
            'description' => 'Student reported an incident and agreed to inform their adviser.',
            'notify_adviser' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.reportedBy', 'Guidance Office');
        $response->assertJsonPath('data.notifyAdviser', true);

        $this->assertDatabaseHas('violations', [
            'student_id' => $student->id,
            'reported_by' => $guidance->id,
            'notify_adviser' => true,
        ]);

        // Advisory teacher must receive notification because opted in
        Event::assertDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id
                && str_contains($event->message, 'reported directly to the Guidance Office');
        });

        // When guidance updates the status later, adviser must also be notified
        $violationId = $response->json('data.id');
        $guidanceUpdater = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Bob']);

        $updateResponse = $this->actingAs($guidanceUpdater)->putJson("/api/guidance/violations/{$violationId}", [
            'status' => 'under_review',
        ]);
        $updateResponse->assertOk();

        // Advisory teacher must receive status change notification
        Event::assertDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id
                && str_contains($event->message, 'updated by the Guidance Office to Under Review');
        });
    }

    public function test_guidance_direct_report_is_emailed_to_other_guidance_assistants(): void
    {
        Event::fake([UserNotification::class]);
        Storage::fake('local');
        $emailData = null;
        Mail::shouldReceive('send')
            ->once()
            ->withArgs(function ($viewName, $data, $callback) use (&$emailData): bool {
                $emailData = $data;

                return $viewName === 'emails.violation-status-updated'
                    && is_callable($callback);
            });

        $guidance = User::factory()->create(['role' => 'guidance']);
        User::factory()->create([
            'role' => 'guidance_assistant',
            'email' => 'assistant@viola.edu',
        ]);
        $student = Student::create([
            'student_id' => 'STU-ASST-EMAIL',
            'first_name' => 'Email',
            'last_name' => 'Test',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);

        $this->actingAs($guidance)->post(
            '/api/guidance/violations',
            [
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'incident_at' => now()->toDateString(),
                'location' => 'Library',
                'description' => 'A reported incident <script>unsafe content</script>.',
                'evidence' => UploadedFile::fake()->image('cyberbullying-evidence.png'),
            ],
            ['Accept' => 'application/json']
        )
            ->assertCreated();

        $this->assertIsArray($emailData);
        $this->assertSame('New Violation Report', $emailData['emailTitle']);
        $this->assertSame('STU-ASST-EMAIL', $emailData['additionalDetails']['Student ID']);

        $html = view('emails.violation-status-updated', $emailData)->render();

        $this->assertStringContainsString('background-color: #1f2937;', $html);
        $this->assertStringContainsString('New Violation Report', $html);
        $this->assertStringContainsString('Description', $html);
        $this->assertStringContainsString('&lt;script&gt;unsafe content&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>unsafe content</script>', $html);
    }

    public function test_teacher_violation_history_includes_only_opted_in_direct_guidance_reports_for_their_students(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $guidance = User::factory()->create(['role' => 'guidance']);
        $otherTeacher = User::factory()->create(['role' => 'teacher']);
        $schoolYear = StudentEnrollment::currentSchoolYear();

        $student = Student::create([
            'student_id' => 'STU-HISTORY-SHARED',
            'first_name' => 'History',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => $schoolYear,
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);
        $sharedReport = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'Student consented to adviser notification.',
            'status' => 'reported',
            'notify_adviser' => true,
        ]);
        Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'Student did not consent to adviser notification.',
            'status' => 'reported',
            'notify_adviser' => false,
        ]);
        $otherStudent = Student::create([
            'student_id' => 'STU-HISTORY-OTHER',
            'first_name' => 'Other',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => $schoolYear,
        ]);
        $otherEnrollment = StudentEnrollment::create([
            'student_id' => $otherStudent->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $otherTeacher->id,
            'status' => 'active',
        ]);
        Violation::create([
            'student_id' => $otherStudent->id,
            'enrollment_id' => $otherEnrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $guidance->id,
            'incident_at' => now(),
            'description' => 'Report for another adviser.',
            'status' => 'reported',
            'notify_adviser' => true,
        ]);

        $response = $this->actingAs($teacher)
            ->getJson('/api/teacher/violations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reportSource', 'Guidance Office');

        $this->assertSame(
            IdHasher::encode($sharedReport->id),
            $response->json('data.0.id'),
        );
    }

    public function test_teacher_reported_violations_have_notify_adviser_true_by_default(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();

        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Adviser', 'email' => 'teacher@viola.edu']);
        $guidance = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Santos']);

        $student = Student::create([
            'student_id' => 'STU-102',
            'first_name' => 'Jose',
            'last_name' => 'Rizal',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Rizal',
            'school_year' => '2026-2027',
        ]);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 10',
            'section' => 'Rizal',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $violationType = ViolationType::create([
            'name' => 'Disruptive Behavior or Pranks',
            'category' => 'First Level',
            'is_active' => true,
        ]);

        // Teacher submits report
        $response = $this->actingAs($teacher)->postJson('/api/teacher/violations', [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => now()->toDateString(),
            'description' => 'Student cut classes during afternoon period.',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.notifyAdviser', true);

        $this->assertDatabaseHas('violations', [
            'student_id' => $student->id,
            'reported_by' => $teacher->id,
            'notify_adviser' => true,
        ]);

        // When guidance updates the case status, the teacher receives the notification
        $violationId = $response->json('data.id');
        $updateResponse = $this->actingAs($guidance)->putJson("/api/guidance/violations/{$violationId}", [
            'status' => 'resolved',
        ]);
        $updateResponse->assertOk();

        Event::assertDispatched(UserNotification::class, function ($event) use ($teacher) {
            return $event->userId === $teacher->id;
        });
    }

    public function test_teacher_report_preserves_the_submitted_incident_date_and_time(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();
        Storage::fake('local');

        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'STU-TIMESTAMP',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'school_year' => StudentEnrollment::currentSchoolYear(),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => StudentEnrollment::currentSchoolYear(),
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);
        $incidentAt = now()->subDay()->setTime(9, 15, 0);

        $futureIncidentAt = now()->addDay()->format('Y-m-d\TH:i');
        $futureReport = [
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'incident_at' => $futureIncidentAt,
            'description' => 'A test incident with a future date.',
        ];

        $this->actingAs($teacher)
            ->postJson('/api/teacher/violations', $futureReport)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['incident_at']);

        $guidance = User::factory()->create(['role' => 'guidance']);
        $this->actingAs($guidance)
            ->postJson('/api/guidance/violations', $futureReport)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['incident_at']);

        $tooOldReport = $futureReport;
        $tooOldReport['incident_at'] = now()
            ->startOfMinute()
            ->subDays(7)
            ->subMinute()
            ->format('Y-m-d\TH:i');

        $this->actingAs($teacher)
            ->postJson('/api/teacher/violations', $tooOldReport)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['incident_at']);

        $this->assertDatabaseCount('violations', 0);

        $this->actingAs($teacher)->post(
            '/api/teacher/violations',
            [
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'incident_at' => $incidentAt->format('Y-m-d\TH:i'),
                'description' => 'A test incident with a specific time.',
                'evidence' => UploadedFile::fake()->image('cyberbullying-evidence.png'),
            ],
            ['Accept' => 'application/json']
        )
            ->assertCreated();

        $this->assertDatabaseHas('violations', [
            'student_id' => $student->id,
            'incident_at' => $incidentAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_teacher_student_search_returns_only_minimum_fields_across_advisories(): void
    {
        $teacher1 = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Alpha']);
        $teacher2 = User::factory()->create(['role' => 'teacher', 'name' => 'Teacher Beta']);
        $schoolYear = StudentEnrollment::currentSchoolYear();

        $student1 = Student::create([
            'student_id' => 'STU-ALPHA',
            'first_name' => 'Alpha',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => $schoolYear,
        ]);

        $student2 = Student::create([
            'student_id' => 'STU-BETA',
            'first_name' => 'Beta',
            'last_name' => 'Student',
            'status' => 'active',
            'grade_level' => 'Grade 12',
            'section' => 'HUMSS B',
            'school_year' => $schoolYear,
            'email' => 'beta.student@example.test',
            'contact' => '555-0102',
        ]);

        StudentEnrollment::create([
            'student_id' => $student1->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher1->id,
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'student_id' => $student2->id,
            'school_year' => $schoolYear,
            'grade_level' => 'Grade 12',
            'section' => 'HUMSS B',
            'teacher_id' => $teacher2->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher1)
            ->getJson('/api/teacher/violations/students?search=beta%20student');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Beta Student');
        $response->assertJsonPath('data.0.grade_level', 'Grade 12');
        $response->assertJsonPath('data.0.section', 'HUMSS B');
        $this->assertSame(
            ['enrollment_id', 'name', 'grade_level', 'section'],
            array_keys($response->json('data.0'))
        );
        $response->assertJsonMissingPath('data.0.student_id');
        $response->assertJsonMissingPath('data.0.school_year');
        $response->assertJsonMissingPath('data.0.teacher_name');
    }

    public function test_teacher_student_search_requires_at_least_two_characters(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->getJson('/api/teacher/violations/students')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');

        $this->actingAs($teacher)
            ->getJson('/api/teacher/violations/students?search=%20%20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }

    public function test_teacher_student_search_is_limited_to_twenty_results(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $schoolYear = StudentEnrollment::currentSchoolYear();

        for ($index = 1; $index <= 21; $index++) {
            $student = Student::create([
                'student_id' => 'STU-LIMIT-'.$index,
                'first_name' => 'Searchable',
                'last_name' => 'Student '.$index,
                'status' => 'active',
                'grade_level' => 'Grade 10',
                'section' => 'Emerald',
                'school_year' => $schoolYear,
            ]);

            StudentEnrollment::create([
                'student_id' => $student->id,
                'school_year' => $schoolYear,
                'grade_level' => 'Grade 10',
                'section' => 'Emerald',
                'teacher_id' => $teacher->id,
                'status' => 'active',
            ]);
        }

        $response = $this->actingAs($teacher)
            ->getJson('/api/teacher/violations/students?search=Searchable');

        $response->assertOk();
        $response->assertJsonCount(20, 'data');
    }

    public function test_teacher_can_report_non_advisory_student_and_notifies_guidance_adviser_and_parent(): void
    {
        Event::fake([UserNotification::class]);
        Mail::fake();
        Storage::fake('local');

        $reportingTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Math Teacher', 'email' => 'math@viola.edu']);
        $advisoryTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Advisory Teacher', 'email' => 'adviser@viola.edu']);
        $guidance = User::factory()->create(['role' => 'guidance', 'name' => 'Counselor Santos']);
        $parent = User::factory()->create(['role' => 'parent', 'name' => 'Parent Dela Cruz', 'email' => 'parent@viola.edu']);

        $student = Student::create([
            'student_id' => 'STU-300',
            'first_name' => 'Juan',
            'last_name' => 'Tamad',
            'status' => 'active',
            'grade_level' => 'Grade 11',
            'section' => 'Emerald',
            'school_year' => '2026-2027',
        ]);
        $student->parents()->attach($parent->id);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'Emerald',
            'teacher_id' => $advisoryTeacher->id,
            'status' => 'active',
        ]);

        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);

        // Math teacher reports student who belongs to Advisory Teacher
        $response = $this->actingAs($reportingTeacher)->post(
            '/api/teacher/violations',
            [
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'incident_at' => now()->toDateString(),
                'description' => 'Student used inappropriate language during Math period.',
                'evidence' => UploadedFile::fake()->image('cyberbullying-evidence.png'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();
        $response->assertJsonPath('data.notifyAdviser', true);

        // 1. Guidance notified
        Event::assertDispatched(UserNotification::class, function ($event) use ($guidance) {
            return $event->userId === $guidance->id;
        });

        // 2. Class adviser notified of incident reported by subject teacher
        Event::assertDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id
                && str_contains($event->message, 'submitted by Math Teacher');
        });

        // 3. Parent notified
        Event::assertDispatched(UserNotification::class, function ($event) use ($parent) {
            return $event->userId === $parent->id;
        });

        // Reporting teacher does not receive redundant self-notification on report creation
        Event::assertNotDispatched(UserNotification::class, function ($event) use ($reportingTeacher) {
            return $event->userId === $reportingTeacher->id;
        });

        // When Guidance reviews the report, BOTH reporting teacher AND advisory teacher receive status updates
        $violationId = $response->json('data.id');
        $updateResponse = $this->actingAs($guidance)->putJson("/api/guidance/violations/{$violationId}", [
            'status' => 'under_review',
        ]);
        $updateResponse->assertOk();

        // Reporting teacher notified of review status
        Event::assertDispatched(UserNotification::class, function ($event) use ($reportingTeacher) {
            return $event->userId === $reportingTeacher->id;
        });

        // Advisory teacher notified of review status
        Event::assertDispatched(UserNotification::class, function ($event) use ($advisoryTeacher) {
            return $event->userId === $advisoryTeacher->id
                && str_contains($event->message, 'updated by the Guidance Office to Under Review');
        });
    }
}
