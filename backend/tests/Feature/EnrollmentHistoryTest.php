<?php

namespace Tests\Feature;

use App\Events\UserNotification;
use App\Models\ParentInformation;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Services\IdHasher;
use App\Services\Sf1StudentImportParser;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class EnrollmentHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_new_lrn_creates_a_student_identity_and_enrollment(): void
    {
        $teacher = $this->makeUser('teacher');

        $response = $this->actingAs($teacher)->postJson(
            '/api/teacher/students',
            $this->studentPayload('LRN-001', '2026-2027')
        );

        $response->assertCreated();

        $student = Student::where('student_id', 'LRN-001')->firstOrFail();
        $enrollment = StudentEnrollment::where('student_id', $student->id)
            ->firstOrFail();

        $response->assertJsonPath('student.student_id', 'LRN-001');
        $response->assertJsonPath('student.enrollment_id', IdHasher::encode($enrollment->id));
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'teacher_id' => $teacher->id,
        ]);
    }

    public function test_existing_lrn_creates_a_new_enrollment_for_a_new_year(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-002');

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'inactive',
        ]);

        $response = $this->actingAs($teacher)->postJson(
            '/api/teacher/students',
            $this->studentPayload('LRN-002', '2026-2027')
        );

        $response->assertCreated();
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('student_enrollments', 2);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
        ]);
    }

    public function test_same_lrn_and_school_year_is_rejected(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-003');

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher)->postJson(
            '/api/teacher/students',
            $this->studentPayload('LRN-003', '2026-2027')
        );

        $response->assertConflict();
        $response->assertJsonPath(
            'message',
            'This student is already enrolled for the selected school year.'
        );
        $this->assertDatabaseCount('student_enrollments', 1);
    }

    public function test_teacher_can_update_student_information_when_parent_account_is_linked(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-UPDATE');
        $parentAccount = $this->makeUser('parent');
        $student->parents()->attach($parentAccount->id);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        ParentInformation::create([
            'student_id' => $student->id,
            'parent_name' => 'Original Guardian',
            'parent_email' => null,
            'parent_contact' => null,
        ]);

        $response = $this->actingAs($teacher)->putJson(
            '/api/teacher/students/'.IdHasher::encode($enrollment->id),
            [
                'student_id' => 'LRN-UPDATE',
                'first_name' => 'Updated',
                'middle_name' => null,
                'last_name' => 'Student',
                'email' => 'updated@example.com',
                'contact' => '09123456789',
                'parent_name' => 'Updated Guardian',
                'parent_email' => 'guardian@example.com',
                'parent_contact' => '09987654321',
                'grade_level' => 'Grade 12',
                'section' => 'STEM B',
                'school_year' => '2026-2027',
                'status' => 'active',
            ]
        );

        $response->assertOk()
            ->assertJsonPath('student.enrollment_id', IdHasher::encode($enrollment->id))
            ->assertJsonPath('student.first_name', 'Updated')
            ->assertJsonPath('student.email', 'updated@example.com')
            ->assertJsonPath('student.parent.name', 'Updated Guardian');

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'first_name' => 'Updated',
            'email' => 'updated@example.com',
            'contact' => '09123456789',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $enrollment->id,
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
        ]);
        $this->assertDatabaseHas('parent_information', [
            'student_id' => $student->id,
            'parent_name' => 'Updated Guardian',
            'parent_email' => 'guardian@example.com',
            'parent_contact' => '09987654321',
        ]);

        $this->actingAs($teacher)->getJson('/api/teacher/students')
            ->assertOk()
            ->assertJsonPath('students.0.parent.name', 'Updated Guardian')
            ->assertJsonPath('students.0.parent.email', 'guardian@example.com')
            ->assertJsonPath('students.0.parent.contact', '09987654321');
    }

    public function test_teacher_roster_keeps_student_parent_information_when_account_is_linked(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-PARENT-SOURCE');
        $parentAccount = $this->makeUser('parent');
        $student->parents()->attach($parentAccount->id);
        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        ParentInformation::create([
            'student_id' => $student->id,
            'parent_name' => 'SF-1 Guardian',
            'parent_email' => 'sf1.guardian@example.test',
            'parent_contact' => '09123456789',
        ]);

        $this->actingAs($teacher)->getJson('/api/teacher/students')
            ->assertOk()
            ->assertJsonPath('students.0.parent.name', 'SF-1 Guardian')
            ->assertJsonPath('students.0.parent.email', 'sf1.guardian@example.test')
            ->assertJsonPath('students.0.parent.contact', '09123456789');

        $this->assertDatabaseHas('parent_information', [
            'student_id' => $student->id,
            'parent_name' => 'SF-1 Guardian',
            'parent_email' => 'sf1.guardian@example.test',
            'parent_contact' => '09123456789',
        ]);
    }

    public function test_student_creation_does_not_expose_internal_exception_details(): void
    {
        $teacher = $this->makeUser('teacher');

        Student::creating(function () {
            throw new \RuntimeException('Sensitive database exception details.');
        });

        $response = $this->actingAs($teacher)->postJson(
            '/api/teacher/students',
            $this->studentPayload('LRN-ERROR', '2026-2027')
        );

        $response->assertInternalServerError();
        $response->assertJsonPath('message', 'Unable to add student.');
        $this->assertStringNotContainsString(
            'Sensitive database exception details.',
            $response->getContent()
        );
        $this->assertDatabaseCount('students', 0);
    }

    public function test_teacher_roster_shows_only_the_latest_enrollment_for_each_student(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-003A');

        $olderEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'inactive',
        ]);

        $newerEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher)->getJson('/api/teacher/students');

        $response->assertOk();
        $response->assertJsonCount(1, 'students');
        $response->assertJsonPath('students.0.student_id', 'LRN-003A');
        $response->assertJsonPath('students.0.school_year', '2026-2027');
        $response->assertJsonPath('students.0.enrollment_id', IdHasher::encode($newerEnrollment->id));
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $olderEnrollment->id,
            'student_id' => $student->id,
            'school_year' => '2025-2026',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $newerEnrollment->id,
            'student_id' => $student->id,
            'school_year' => '2026-2027',
        ]);
    }

    public function test_teacher_roster_shows_current_school_year_even_when_future_enrollment_exists(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-003B');

        $currentEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $futureEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2027-2028',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher)->getJson('/api/teacher/students');

        $response->assertOk();
        $response->assertJsonCount(1, 'students');
        $response->assertJsonPath('students.0.student_id', 'LRN-003B');
        $response->assertJsonPath('students.0.school_year', '2026-2027');
        $response->assertJsonPath('students.0.enrollment_id', IdHasher::encode($currentEnrollment->id));
    }

    public function test_teacher_roster_excludes_historical_enrollments_from_previous_years(): void
    {
        $teacher = $this->makeUser('teacher');
        $pastStudent = $this->makeStudent('LRN-PAST');

        StudentEnrollment::create([
            'student_id' => $pastStudent->id,
            'school_year' => '2024-2025',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher)->getJson('/api/teacher/students');

        $response->assertOk();
        $response->assertJsonCount(0, 'students');
    }

    public function test_teacher_dashboard_count_matches_active_current_year_enrollees(): void
    {
        $teacher = $this->makeUser('teacher');
        $pastStudent = $this->makeStudent('LRN-D1');
        $currentStudent = $this->makeStudent('LRN-D2');
        $futureStudent = $this->makeStudent('LRN-D3');

        // Past enrollment (active status, but historical year)
        StudentEnrollment::create([
            'student_id' => $pastStudent->id,
            'school_year' => '2024-2025',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        // Current enrollment (active status, current year)
        $currentEnrollment = StudentEnrollment::create([
            'student_id' => $currentStudent->id,
            'school_year' => '2026-2027',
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

        foreach (['reported', 'under_review', 'resolved', 'closed'] as $status) {
            Violation::create([
                'student_id' => $currentStudent->id,
                'enrollment_id' => $currentEnrollment->id,
                'violation_type_id' => $violationType->id,
                'reported_by' => $teacher->id,
                'incident_at' => now(),
                'description' => "{$status} report.",
                'status' => $status,
            ]);
        }

        // Future enrollment (active status, future year)
        StudentEnrollment::create([
            'student_id' => $futureStudent->id,
            'school_year' => '2027-2028',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($teacher)->getJson('/api/teacher/dashboard');

        $response->assertOk();
        // Should only count the 1 current active enrollment, not historical or future!
        $response->assertJsonPath('statistics.total_students', 1);
        $response->assertJsonPath('statistics.total_violations', 4);
        $response->assertJsonPath('statistics.pending_reports', 2);
        $response->assertJsonPath('statistics.resolved_reports', 2);
        $response->assertJsonPath('current_school_year', '2026-2027');
    }

    public function test_current_school_year_automatically_matches_date_without_env(): void
    {
        config(['app.current_school_year' => null]);

        $student = $this->makeStudent('LRN-DATE');

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'inactive',
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2027-2028',
            'grade_level' => 'Grade 12',
            'section' => 'STEM C',
            'status' => 'active',
        ]);

        // During 1st semester of 2026-2027 (October 2026)
        $this->travelTo(Carbon::parse('2026-10-15'));
        $this->assertSame('2026-2027', StudentEnrollment::currentSchoolYear());

        // During 2nd semester of 2026-2027 (February 2027)
        $this->travelTo(Carbon::parse('2027-02-20'));
        $this->assertSame('2026-2027', StudentEnrollment::currentSchoolYear());

        // Automatically rolls over to next school year in July 2027 without touching .env
        $this->travelTo(Carbon::parse('2027-07-05'));
        $this->assertSame('2027-2028', StudentEnrollment::currentSchoolYear());
    }

    public function test_guidance_dashboard_only_counts_active_students_in_current_school_year(): void
    {
        $guidance = $this->makeUser('guidance');
        $pastStudent = $this->makeStudent('LRN-G-PAST');
        $currentStudent = $this->makeStudent('LRN-G-CURR');
        $futureStudent = $this->makeStudent('LRN-G-FUTR');

        // Past active enrollment (2024-2025)
        StudentEnrollment::create([
            'student_id' => $pastStudent->id,
            'school_year' => '2024-2025',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'active',
        ]);

        // Current active enrollment (2026-2027)
        StudentEnrollment::create([
            'student_id' => $currentStudent->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'active',
        ]);

        // Future active enrollment (2027-2028)
        StudentEnrollment::create([
            'student_id' => $futureStudent->id,
            'school_year' => '2027-2028',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'status' => 'active',
        ]);

        $response = $this->actingAs($guidance)->getJson('/api/guidance/dashboard');

        $response->assertOk();
        // Should strictly be 1 (only the current 2026-2027 active student)!
        $response->assertJsonPath('data.total_students', 1);
        $response->assertJsonPath('data.current_school_year', '2026-2027');
    }

    public function test_guidance_students_tab_shows_current_school_year_and_excludes_historical_and_future(): void
    {
        $guidance = $this->makeUser('guidance');
        $pastStudent = $this->makeStudent('LRN-G-HIST');
        $dualStudent = $this->makeStudent('LRN-G-DUAL');

        // Historical student only has 2024-2025 enrollment
        StudentEnrollment::create([
            'student_id' => $pastStudent->id,
            'school_year' => '2024-2025',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'active',
        ]);

        // Dual student has current 2026-2027 and future 2027-2028 enrollment
        $currEnrollment = StudentEnrollment::create([
            'student_id' => $dualStudent->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'active',
        ]);

        $futureEnrollment = StudentEnrollment::create([
            'student_id' => $dualStudent->id,
            'school_year' => '2027-2028',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'status' => 'active',
        ]);

        $response = $this->actingAs($guidance)->getJson('/api/guidance/students');

        $response->assertOk();
        // Only 1 student (dualStudent) should be listed, past student is excluded!
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.studentId', 'LRN-G-DUAL');
        // And the school year must be 2026-2027 (current), NOT 2027-2028 (future)!
        $response->assertJsonPath('data.0.schoolYear', '2026-2027');
        $response->assertJsonPath('data.0.enrollmentId', IdHasher::encode($currEnrollment->id));
    }

    public function test_bulk_import_reuses_an_existing_lrn_for_a_new_year(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('LRN-004');

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'inactive',
        ]);

        $csv = implode("\n", [
            'student_id,first_name,middle_name,last_name,student_email,student_contact,parent_name,parent_email,parent_contact,grade_level,section,school_year',
            'LRN-004,Updated,,Student,,,Parent Name,,,Grade 12,STEM B,2026-2027',
        ]);

        $response = $this->actingAs($teacher)->post(
            '/api/teacher/students/bulk',
            [
                'file' => UploadedFile::fake()->createWithContent(
                    'students.csv',
                    $csv
                ),
            ]
        );

        $response->assertOk();
        $response->assertJsonPath('created_count', 1);
        $response->assertJsonPath('reused_count', 1);
        $response->assertJsonPath('new_identity_count', 0);
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('student_enrollments', 2);
    }

    public function test_sf1_upload_enrolls_students_and_saves_parent_contact(): void
    {
        $teacher = $this->makeUser('teacher');
        $student = $this->makeStudent('000000000001');
        $student->update([
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
        ]);
        ParentInformation::create([
            'student_id' => $student->id,
            'parent_name' => 'Old Parent Name',
            'parent_email' => 'parent@example.com',
            'parent_contact' => '09180000000',
        ]);
        $parent = $this->makeUser('parent');
        DB::table('parent_students')->insert([
            'parent_id' => $parent->id,
            'student_id' => $student->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->post(
            '/api/teacher/students/bulk',
            ['file' => $this->makeSf1File()]
        );

        $response->assertOk()
            ->assertJsonPath('created_count', 1)
            ->assertJsonPath('reused_count', 1);

        $student->refresh();
        $this->assertSame('Juan', $student->first_name);
        $this->assertSame('Dela Cruz', $student->last_name);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
        ]);
        $this->assertDatabaseHas('parent_information', [
            'student_id' => $student->id,
            'parent_name' => 'Dela Cruz, Maria, Santos',
            'parent_contact' => '09170000000',
            'parent_email' => 'parent@example.com',
        ]);

        $this->assertSame('09170000000', $parent->fresh()->phone);
        $this->assertSame(1, User::where('role', 'parent')->count());
    }

    public function test_sf1_parser_normalizes_parent_contacts_to_eleven_digits(): void
    {
        $parser = app(Sf1StudentImportParser::class);

        foreach ([
            9170000000 => '09170000000',
            '09 1700-00000' => '09170000000',
            '+63 917-000-0000' => '09170000000',
        ] as $contact => $expected) {
            $file = $this->makeSf1File(1, $contact);
            $parsed = $parser->parse($file->getRealPath());

            $this->assertSame(
                $expected,
                $parsed['rows'][0]['parent_contact'],
                "Failed to normalize SF1 contact: {$contact}"
            );
        }
    }

    public function test_sf1_parser_reads_template_metadata_and_pads_lrn_to_twelve_digits(): void
    {
        $file = $this->makeSf1File(20260017);
        $parsed = app(Sf1StudentImportParser::class)
            ->parse($file->getRealPath());

        $this->assertSame('2026-2027', $parsed['school_year']);
        $this->assertSame('Grade 11', $parsed['grade_level']);
        $this->assertSame('STEM A', $parsed['section']);
        $this->assertSame('000020260017', $parsed['rows'][0]['student_id']);
    }

    public function test_sf1_parser_skips_unavailable_parent_names(): void
    {
        $parser = app(Sf1StudentImportParser::class);

        foreach (['N/A', 'n/a', 'NA', 'na', 'none', 'None', 'N.A.', ''] as $placeholder) {
            $file = $this->makeSf1File(
                20260017,
                9170000000,
                $placeholder,
                'Dela Cruz, Maria, Santos',
                'Dela Cruz, Pedro, Garcia'
            );
            $parsed = $parser->parse($file->getRealPath());

            $this->assertSame(
                'Dela Cruz, Maria, Santos',
                $parsed['rows'][0]['parent_name'],
                "Failed to skip parent placeholder: {$placeholder}"
            );
        }
    }

    public function test_guidance_parent_upload_uses_sf1_contact_when_csv_phone_is_blank(): void
    {
        $teacher = $this->makeUser('teacher');
        $this->actingAs($teacher)->post(
            '/api/teacher/students/bulk',
            ['file' => $this->makeSf1File()]
        )->assertOk();

        Mail::fake();
        $guidance = $this->makeUser('guidance');
        $csv = implode("\n", [
            'name,email,phone,student_lrn',
            'Parent Example,parent@example.com,,000000000001',
        ]);

        $response = $this->actingAs($guidance)->post(
            '/api/guidance/accounts/parents/bulk',
            [
                'file' => UploadedFile::fake()->createWithContent(
                    'parents.csv',
                    $csv
                ),
            ]
        );

        $response->assertCreated()
            ->assertJsonPath('summary.newAccounts', 1);
        $this->assertDatabaseHas('users', [
            'email' => 'parent@example.com',
            'role' => 'parent',
            'phone' => '09170000000',
        ]);
        $this->assertDatabaseHas('parent_students', [
            'student_id' => Student::where(
                'student_id',
                '000000000001'
            )->value('id'),
        ]);
    }

    public function test_violation_and_intervention_remain_owned_by_the_enrollment(): void
    {
        $teacher = $this->makeUser('teacher');
        $guidance = $this->makeUser('guidance');
        $student = $this->makeStudent('LRN-005');
        $student->update(['status' => 'active']);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'category' => 'Behavior',
            'name' => 'Disruptive Behavior',
            'description' => null,
            'is_active' => true,
        ]);

        Event::fake([UserNotification::class]);
        Mail::fake();

        $violationResponse = $this->actingAs($teacher)->postJson(
            '/api/teacher/violations',
            [
                'enrollment_id' => $enrollment->id,
                'violation_type_id' => $violationType->id,
                'incident_at' => '2026-08-15',
                'description' => 'Repeated disruption.',
            ]
        );

        $violationResponse->assertCreated();
        $violation = Violation::firstOrFail();
        $violation->update(['status' => 'under_review']);

        $interventionResponse = $this->actingAs($guidance)->postJson(
            '/api/guidance/interventions',
            [
                'enrollment_id' => $enrollment->id,
                'violation_id' => $violation->id,
                'intervention_type' => 'Counseling',
                'reason' => 'Follow-up required.',
                'start_date' => '2026-08-16',
                'status' => 'scheduled',
                'notes' => 'Initial counseling session.',
            ]
        );

        $interventionResponse->assertCreated();
        $this->assertDatabaseHas('violations', [
            'id' => $violation->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
        ]);
        $this->assertDatabaseHas('interventions', [
            'violation_id' => $violation->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
        ]);

        $duplicateIntervention = [
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $violation->id,
            'recorded_by' => $guidance->id,
            'intervention_type' => 'Duplicate',
            'start_date' => '2026-08-16',
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::table('interventions')->insert($duplicateIntervention);
            $this->fail('The database should reject a second intervention for one violation.');
        } catch (QueryException) {
            $this->assertDatabaseCount('interventions', 1);
        }

        $interventionList = $this->actingAs($guidance)->getJson('/api/guidance/interventions');
        $interventionList->assertOk();
        $interventionList->assertJsonPath(
            'data.0.violationId',
            IdHasher::encode($violation->id)
        );
    }

    public function test_archive_isolated_by_school_year(): void
    {
        $guidance = $this->makeUser('guidance');
        $student = $this->makeStudent('LRN-006');
        $oldEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'inactive',
        ]);
        $newEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'status' => 'active',
        ]);
        $violationType = ViolationType::create([
            'category' => 'Behavior',
            'name' => 'Disruptive Behavior',
            'description' => null,
            'is_active' => true,
        ]);

        Violation::create($this->violationAttributes(
            $student,
            $oldEnrollment,
            $violationType,
            $guidance
        ));
        Violation::create($this->violationAttributes(
            $student,
            $newEnrollment,
            $violationType,
            $guidance
        ));

        $response = $this->actingAs($guidance)->getJson(
            '/api/guidance/archive?school_year=2025-2026'
        );

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.schoolYear', '2025-2026');
        $response->assertJsonPath('data.0.violationCount', 1);
        $response->assertJsonPath('schoolYearStats.2025-2026.students', 1);
        $response->assertJsonPath('schoolYearStats.2025-2026.violations', 1);
        $response->assertJsonPath('schoolYearStats.2026-2027.students', 1);
        $response->assertJsonPath('schoolYearStats.2026-2027.violations', 1);

        $detailResponse = $this->actingAs($guidance)->getJson(
            "/api/guidance/archive/{$student->id}?school_year=2025-2026"
        );

        $detailResponse->assertOk();
        $detailResponse->assertJsonPath('data.schoolYear', '2025-2026');
        $detailResponse->assertJsonCount(1, 'data.violations');
    }

    public function test_non_guidance_users_cannot_access_the_archive(): void
    {
        $teacher = $this->makeUser('teacher');

        $response = $this->actingAs($teacher)->getJson(
            '/api/guidance/archive'
        );

        $response->assertForbidden();
    }

    public function test_parent_dashboard_uses_the_latest_enrollment(): void
    {
        $parent = $this->makeUser('parent');
        $student = $this->makeStudent('LRN-007');
        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2025-2026',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'status' => 'inactive',
        ]);
        $latestEnrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 12',
            'section' => 'STEM B',
            'status' => 'active',
        ]);
        $student->parents()->attach($parent->id);

        $otherStudent = $this->makeStudent('LRN-008');
        $otherStudent->update(['first_name' => 'Zebra']);
        StudentEnrollment::create([
            'student_id' => $otherStudent->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 10',
            'section' => 'Emerald',
            'status' => 'active',
        ]);
        $otherStudent->parents()->attach($parent->id);

        $teacher = $this->makeUser('teacher');
        $violationType = ViolationType::create([
            'name' => 'Cyber-Bullying',
            'category' => 'Bullying',
            'is_active' => true,
        ]);

        foreach (['reported', 'under_review', 'resolved', 'closed'] as $status) {
            Violation::create([
                'student_id' => $student->id,
                'enrollment_id' => $latestEnrollment->id,
                'violation_type_id' => $violationType->id,
                'reported_by' => $teacher->id,
                'incident_at' => now(),
                'description' => "{$status} report.",
                'status' => $status,
            ]);
        }

        $response = $this->actingAs($parent)->getJson(
            '/api/parent/dashboard'
        );

        $response->assertOk();
        $response->assertJsonPath(
            'student.enrollment_id',
            IdHasher::encode($latestEnrollment->id)
        );
        $response->assertJsonPath('student.school_year', '2026-2027');
        $response->assertJsonPath('student.grade', 'Grade 12');
        $response->assertJsonPath('statistics.total_violations', 4);
        $response->assertJsonPath('statistics.under_review', 2);
        $response->assertJsonPath('statistics.resolved', 2);
        $response->assertJsonCount(2, 'children');

        $selectedStudentHash = IdHasher::encode($otherStudent->id);
        $selectedDashboard = $this->actingAs($parent)->getJson(
            "/api/parent/dashboard?student_id={$selectedStudentHash}"
        );
        $selectedDashboard->assertOk()
            ->assertJsonPath('student.id', $selectedStudentHash)
            ->assertJsonPath('statistics.total_violations', 0);

        $this->actingAs($parent)->getJson(
            "/api/parent/violations?student_id={$selectedStudentHash}"
        )
            ->assertOk()
            ->assertJsonPath('student.id', $selectedStudentHash)
            ->assertJsonCount(2, 'children');

        $unlinkedStudent = $this->makeStudent('LRN-UNLINKED');
        $this->makeUser('parent')->children()->attach($unlinkedStudent->id);

        $this->actingAs($parent)->getJson(
            '/api/parent/dashboard?student_id='.IdHasher::encode($unlinkedStudent->id)
        )->assertNotFound();

        $this->actingAs($parent)->getJson(
            '/api/parent/violations?student_id='.IdHasher::encode($unlinkedStudent->id)
        )->assertNotFound();
    }

    private function makeUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
        ]);
    }

    private function makeStudent(string $studentId): Student
    {
        return Student::create([
            'student_id' => $studentId,
            'first_name' => 'Test',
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
    }

    private function studentPayload(
        string $studentId,
        string $schoolYear
    ): array {
        return [
            'student_id' => $studentId,
            'first_name' => 'Test',
            'middle_name' => null,
            'last_name' => 'Student',
            'email' => null,
            'contact' => null,
            'parent_name' => 'Parent Student',
            'parent_email' => null,
            'parent_contact' => null,
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => $schoolYear,
        ];
    }

    private function makeSf1File(
        string|int $studentId = 1,
        string|int $parentContact = 9170000000,
        string $guardianName = '',
        string $motherName = 'Dela Cruz, Maria, Santos',
        string $fatherName = 'Dela Cruz, Pedro, Garcia'
    ): UploadedFile {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'School Form 1 (SF 1) School Register');
        $sheet->setCellValue('Q4', 'School Year');
        $sheet->setCellValue('T4', '2026-2027');
        $sheet->setCellValue('Z4', 'Grade Level');
        $sheet->setCellValue('AE4', '11');
        $sheet->setCellValue('AJ4', 'Section');
        $sheet->setCellValue('AM4', 'STEM A');
        $sheet->setCellValue('A7', $studentId);
        $sheet->setCellValue('C7', 'Dela Cruz, Juan, Santos');
        $sheet->setCellValue('AB7', $fatherName);
        $sheet->setCellValue('AF7', $motherName);
        $sheet->setCellValue('AK7', $guardianName);
        $sheet->setCellValue('AP7', $parentContact);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sf1-test-');
        (new Xls($spreadsheet))->save($temporaryPath);
        $contents = file_get_contents($temporaryPath);
        unlink($temporaryPath);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent(
            'deped-sf1.xls',
            $contents
        );
    }

    private function violationAttributes(
        Student $student,
        StudentEnrollment $enrollment,
        ViolationType $violationType,
        User $reportedBy
    ): array {
        return [
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $violationType->id,
            'reported_by' => $reportedBy->id,
            'incident_at' => now(),
            'location' => null,
            'description' => 'Historical violation.',
            'status' => 'reported',
        ];
    }
}
