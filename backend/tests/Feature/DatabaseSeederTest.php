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
        config()->set('demo.guidance_email', 'guidance-demo@example.test');
        config()->set('demo.guidance_password', 'demo-password');

        $this->seed();

        $user = User::where('email', 'guidance-demo@example.test')->firstOrFail();
        $this->assertSame('guidance', $user->role);
        $this->assertTrue(Hash::check('demo-password', $user->password));

        $user->password = 'changed-after-creation';
        $user->save();

        $this->seed();

        $this->assertTrue(Hash::check('changed-after-creation', $user->fresh()->password));
    }
}
