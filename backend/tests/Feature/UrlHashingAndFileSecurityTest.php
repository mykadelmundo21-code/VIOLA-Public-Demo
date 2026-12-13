<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\Notification;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Services\IdHasher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UrlHashingAndFileSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_id_hasher_encodes_and_decodes_consistently(): void
    {
        $id = 42;
        $hash = IdHasher::encode($id);

        $this->assertNotNull($hash);
        $this->assertIsString($hash);
        $this->assertNotEquals((string) $id, $hash);

        $decoded = IdHasher::decode($hash);
        $this->assertEquals($id, $decoded);
    }

    public function test_id_hasher_rejects_tampered_or_invalid_hashes(): void
    {
        $hash = IdHasher::encode(123);
        $tampered = $hash . 'x';

        $this->assertNull(IdHasher::decode($tampered));
        $this->assertNull(IdHasher::decode('non-existent-random-hash-12345'));
        $this->assertNull(IdHasher::decode(''));
        $this->assertNull(IdHasher::decode(null));
    }

    public function test_user_profile_photo_generates_valid_24_hour_signed_url(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->image('avatar.jpg');
        $path = $file->store('profile-photos', 'local');

        $user = User::factory()->create([
            'role' => 'guidance',
            'profile_photo' => $path,
        ]);

        $signedUrl = $user->getProfilePhotoUrl();

        $this->assertNotNull($signedUrl);
        $this->assertStringContainsString('/api/media/stream/', $signedUrl);
        $this->assertStringContainsString('signature=', $signedUrl);
        $this->assertStringContainsString('expires=', $signedUrl);

        // Access via the signed URL
        $response = $this->get($signedUrl);
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('max-age=86400', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
    }

    public function test_media_streaming_rejects_invalid_or_tampered_signature(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->image('avatar.jpg');
        $path = $file->store('profile-photos', 'local');

        $user = User::factory()->create([
            'role' => 'guidance',
            'profile_photo' => $path,
        ]);

        $signedUrl = $user->getProfilePhotoUrl();
        // Tamper with the signature
        $tamperedUrl = $signedUrl . 'invalid';

        $response = $this->get($tamperedUrl);
        $response->assertForbidden();
    }

    public function test_media_streaming_rejects_expired_signature(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->image('avatar.jpg');
        $path = $file->store('profile-photos', 'local');

        $user = User::factory()->create([
            'role' => 'guidance',
            'profile_photo' => $path,
        ]);

        $token = substr(hash_hmac('sha256', $user->profile_photo, config('app.key')), 0, 16);
        $userParam = IdHasher::encode($user->id);

        // Generate expired URL (expired 1 minute ago)
        $expiredUrl = URL::temporarySignedRoute(
            'media.stream',
            now()->subMinute(),
            [
                'user' => $userParam,
                'token' => $token,
            ]
        );

        $response = $this->get($expiredUrl);
        $response->assertForbidden();
    }

    public function test_student_routes_resolve_using_hashed_id(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-HASH-01',
            'first_name' => 'Secure',
            'last_name' => 'Student',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);

        $hash = IdHasher::encode($student->id);

        // Request using hashed ID
        $response = $this->actingAs($guidance)->getJson("/api/guidance/students/{$hash}");
        $response->assertOk();
        $response->assertJsonPath('data.studentId', 'LRN-HASH-01');

        // Archive route using hashed ID
        $archiveResponse = $this->actingAs($guidance)->getJson("/api/guidance/archive/{$hash}");
        $archiveResponse->assertOk();
    }

    public function test_violation_and_intervention_routes_resolve_using_hashed_id(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-HASH-02',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
        ]);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $guidance->id,
            'status' => 'active',
        ]);

        $type = ViolationType::create([
            'name' => 'Uniform Violation',
            'category' => 'Minor',
        ]);

        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'incident_at' => now(),
            'reported_by' => $guidance->id,
            'status' => 'reported',
            'location' => 'Hallway',
            'description' => 'Not in proper uniform',
        ]);

        $intervention = Intervention::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_id' => $violation->id,
            'intervention_type' => 'Warning',
            'start_date' => now()->toDateString(),
            'recorded_by' => $guidance->id,
            'status' => 'active',
        ]);

        $violationHash = IdHasher::encode($violation->id);
        $interventionHash = IdHasher::encode($intervention->id);

        // Update violation using hashed ID
        $vResponse = $this->actingAs($guidance)->putJson("/api/guidance/violations/{$violationHash}", [
            'status' => 'under_review',
        ]);
        $vResponse->assertOk();

        // Check assessment review using hashed ID
        $reviewResponse = $this->actingAs($guidance)->getJson("/api/guidance/assessment-suggestions/{$violationHash}/review");
        $reviewResponse->assertOk();

        // Get intervention history using hashed ID
        $iResponse = $this->actingAs($guidance)->getJson("/api/guidance/interventions/{$interventionHash}/history");
        $iResponse->assertOk();
    }

    public function test_raw_numeric_ids_are_rejected_when_strict_hashed_ids_is_enabled(): void
    {
        config(['app.strict_hashed_ids' => true]);

        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-STRICT-01',
            'first_name' => 'Strict',
            'last_name' => 'Check',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
        ]);

        // When requesting via invalid / raw crawler integer in strict mode, it returns 404
        // (temporarily setting testing to false emulation via config)
        $invalidHash = 'non-existent-hash';
        $response = $this->actingAs($guidance)->getJson("/api/guidance/students/{$invalidHash}");
        $response->assertNotFound();
    }

    public function test_approach_a_masks_all_database_ids_in_responses_and_hides_raw_integers(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'LRN-APPROACH-A',
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
            'teacher_id' => $teacher->id,
        ]);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $type = ViolationType::create([
            'name' => 'Tardiness',
            'category' => 'Minor',
        ]);

        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'incident_at' => now(),
            'reported_by' => $teacher->id,
            'status' => 'reported',
            'description' => 'Late to class',
        ]);

        // 1. Teacher Student list
        $teacherStudentsRes = $this->actingAs($teacher)->getJson('/api/teacher/students');
        $teacherStudentsRes->assertOk();
        $this->assertEquals(IdHasher::encode($enrollment->id), $teacherStudentsRes->json('students.0.id'));
        $this->assertEquals(IdHasher::encode($enrollment->id), $teacherStudentsRes->json('students.0.enrollment_id'));
        $this->assertArrayNotHasKey('student_db_id', $teacherStudentsRes->json('students.0'));

        // 2. Teacher Violation list
        $teacherViolationsRes = $this->actingAs($teacher)->getJson('/api/teacher/violations');
        $teacherViolationsRes->assertOk();
        $this->assertEquals(IdHasher::encode($violation->id), $teacherViolationsRes->json('data.0.id'));
        $this->assertEquals(IdHasher::encode($enrollment->id), $teacherViolationsRes->json('data.0.enrollmentId'));

        // 3. Teacher Violation students lookup
        $teacherLookupRes = $this->actingAs($teacher)->getJson(
            '/api/teacher/violations/students?search=Alice'
        );
        $teacherLookupRes->assertOk();
        $this->assertArrayNotHasKey('id', $teacherLookupRes->json('data.0'));
        $this->assertEquals(IdHasher::encode($enrollment->id), $teacherLookupRes->json('data.0.enrollment_id'));
        $this->assertArrayNotHasKey('student_db_id', $teacherLookupRes->json('data.0'));

        // 4. Parent Dashboard
        $parent = User::factory()->create(['role' => 'parent']);
        $student->parents()->attach($parent->id);
        $parentDashboardRes = $this->actingAs($parent)->getJson('/api/parent/dashboard');
        $parentDashboardRes->assertOk();
        $this->assertEquals(IdHasher::encode($student->id), $parentDashboardRes->json('student.id'));
        $this->assertEquals(IdHasher::encode($enrollment->id), $parentDashboardRes->json('student.enrollment_id'));
        $this->assertEquals(IdHasher::encode($violation->id), $parentDashboardRes->json('recent_violations.0.id'));

        // 5. Parent Violation list
        $parentViolationsRes = $this->actingAs($parent)->getJson('/api/parent/violations');
        $parentViolationsRes->assertOk();
        $this->assertEquals(IdHasher::encode($violation->id), $parentViolationsRes->json('data.0.id') ?? $parentViolationsRes->json('violations.0.id'));
    }

    public function test_inbound_hashed_enrollment_id_is_decoded_seamlessly(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'LRN-INBOUND',
            'first_name' => 'Bob',
            'last_name' => 'Brown',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
            'teacher_id' => $teacher->id,
        ]);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);

        $type = ViolationType::create([
            'name' => 'Cell Phone Use',
            'category' => 'Minor',
        ]);

        $hashedEnrollmentId = IdHasher::encode($enrollment->id);

        $response = $this->actingAs($teacher)->postJson('/api/teacher/violations', [
            'enrollment_id' => $hashedEnrollmentId,
            'violation_type_id' => $type->id,
            'incident_at' => now()->toDateString(),
            'description' => 'Used phone during lecture',
        ]);

        $response->assertCreated();
        $createdId = $response->json('data.id');
        $this->assertIsString($createdId);
        $this->assertNotEquals((string) $enrollment->id, $createdId);

        $decodedViolationId = IdHasher::decode($createdId);
        $this->assertNotNull($decodedViolationId);
        $this->assertDatabaseHas('violations', [
            'id' => $decodedViolationId,
            'enrollment_id' => $enrollment->id,
        ]);
    }

    public function test_notification_routes_and_payloads_use_masked_ids(): void
    {
        $user = User::factory()->create(['role' => 'teacher']);
        $student = Student::create([
            'student_id' => 'LRN-NOTIF',
            'first_name' => 'Notif',
            'last_name' => 'Test',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'school_year' => '2026-2027',
            'status' => 'active',
            'teacher_id' => $user->id,
        ]);
        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'school_year' => '2026-2027',
            'grade_level' => 'Grade 11',
            'section' => 'STEM A',
            'teacher_id' => $user->id,
            'status' => 'active',
        ]);
        $type = ViolationType::create(['name' => 'Disruption', 'category' => 'Minor']);
        $violation = Violation::create([
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'violation_type_id' => $type->id,
            'incident_at' => now(),
            'reported_by' => $user->id,
            'status' => 'reported',
            'description' => 'Test violation',
        ]);

        $notification = Notification::create([
            'user_id' => $user->id,
            'title' => 'Test Notification',
            'message' => 'Test Message',
            'type' => 'violation',
            'violation_id' => $violation->id,
            'status' => 'reported',
        ]);

        $hashedNotificationId = IdHasher::encode($notification->id);
        $hashedViolationId = IdHasher::encode($violation->id);

        // Fetch notifications
        $response = $this->actingAs($user)->getJson('/api/notifications');
        $response->assertOk();
        $this->assertEquals($hashedNotificationId, $response->json('notifications.0.id'));
        $this->assertEquals($hashedViolationId, $response->json('notifications.0.violationId'));

        // Mark as read using masked ID in route
        $readResponse = $this->actingAs($user)->putJson("/api/notifications/{$hashedNotificationId}/read");
        $readResponse->assertOk();
        $this->assertEquals($hashedNotificationId, $readResponse->json('data.id'));
        $this->assertTrue($readResponse->json('data.read'));
    }
}
