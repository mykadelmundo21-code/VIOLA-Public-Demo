<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_database_seeder_does_not_create_sample_accounts_or_students(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('student_enrollments', 0);
    }

    public function test_database_seeder_creates_configured_guidance_demo_account_once(): void
    {
        config()->set('demo.accounts.guidance.email', 'guidance-demo@example.test');
        config()->set('demo.accounts.guidance.password', 'demo-password');
        config()->set('demo.accounts.teacher.email', 'teacher-demo@example.test');
        config()->set('demo.accounts.teacher.password', 'teacher-password');
        config()->set('demo.accounts.parent.email', 'parent-demo@example.test');
        config()->set('demo.accounts.parent.password', 'parent-password');

        $this->seed();

        $user = User::where('email', 'guidance-demo@example.test')->firstOrFail();
        $this->assertSame('guidance', $user->role);
        $this->assertTrue(Hash::check('demo-password', $user->password));

        $teacher = User::where('email', 'teacher-demo@example.test')->firstOrFail();
        $this->assertSame('teacher', $teacher->role);
        $this->assertTrue(Hash::check('teacher-password', $teacher->password));

        $parent = User::where('email', 'parent-demo@example.test')->firstOrFail();
        $this->assertSame('parent', $parent->role);
        $this->assertTrue(Hash::check('parent-password', $parent->password));

        $user->password = 'changed-after-creation';
        $user->save();

        $this->seed();

        $this->assertTrue(Hash::check('changed-after-creation', $user->fresh()->password));
    }
}
