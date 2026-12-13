<?php

namespace Tests\Feature;

use App\Models\ParentInformation;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuidanceAccountValidationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_teacher_account_rejects_numbers_in_name_and_invalid_phone(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/teacher', [
                'name' => 'Juan Dela Cruz 2',
                'email' => 'juan@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/teacher', [
                'name' => "O'Neil Santos",
                'email' => 'oneil@example.test',
                'phone' => '0917123456',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }

    public function test_account_creation_limits_names_to_forty_characters(): void
    {
        Mail::fake();
        $guidance = User::factory()->create(['role' => 'guidance']);

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/teacher', [
                'name' => str_repeat('A', 41),
                'email' => 'long.name@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/teacher', [
                'name' => str_repeat('A', 40),
                'email' => 'valid.name@example.test',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', str_repeat('A', 40));
    }

    public function test_guidance_account_requires_name_and_email_but_phone_is_optional(): void
    {
        Mail::fake();
        $guidance = User::factory()->create(['role' => 'guidance']);

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/guidance', [
                'name' => 'Valid Guidance Name',
                'phone' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/guidance', [
                'name' => 'Valid Guidance Name',
                'email' => 'valid.guidance@example.test',
                'phone' => '',
                'role' => 'guidance_assistant',
            ])
            ->assertCreated()
            ->assertJsonPath('data.phone', null);
    }

    public function test_parent_account_applies_name_and_phone_validation(): void
    {
        $guidance = User::factory()->create(['role' => 'guidance']);
        $student = Student::create([
            'student_id' => 'LRN-VALIDATION-001',
            'first_name' => 'Student',
            'last_name' => 'Example',
            'grade_level' => 'Grade 7',
            'section' => 'A',
            'school_year' => '2026-2027',
        ]);
        ParentInformation::create([
            'student_id' => $student->id,
            'parent_name' => 'Parent Example',
        ]);

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/parent', [
                'name' => 'Parent 123',
                'email' => 'parent@example.test',
                'student_lrn' => $student->student_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($guidance, 'sanctum')
            ->postJson('/api/guidance/accounts/parent', [
                'name' => 'Parent Example',
                'email' => 'parent@example.test',
                'phone' => '123456789012',
                'student_lrn' => $student->student_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }
}
