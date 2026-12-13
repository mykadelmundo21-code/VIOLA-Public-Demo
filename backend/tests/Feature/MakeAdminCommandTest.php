<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_make_admin_command_creates_administrator_successfully(): void
    {
        $this->artisan('make:admin', [
            '--name' => 'Production Admin',
            '--email' => 'admin@viola-production.edu',
            '--password' => 'SecurePass123!',
            '--phone' => '09171234567',
            '--role' => 'guidance',
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('User account created successfully!');

        $this->assertDatabaseHas('users', [
            'name' => 'Production Admin',
            'email' => 'admin@viola-production.edu',
            'role' => 'guidance',
            'phone' => '09171234567',
            'must_change_password' => false,
        ]);

        $user = User::where('email', 'admin@viola-production.edu')->firstOrFail();
        $this->assertTrue(Hash::check('SecurePass123!', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->notifications_enabled);
        $this->assertTrue($user->case_updates);
    }

    public function test_make_admin_honors_force_change_password_flag(): void
    {
        $this->artisan('make:admin', [
            '--name' => 'First Run Admin',
            '--email' => 'firstadmin@viola-production.edu',
            '--password' => 'TemporaryPass123!',
            '--force-change-password' => true,
        ])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'firstadmin@viola-production.edu',
            'must_change_password' => true,
        ]);
    }

    public function test_make_admin_fails_when_password_too_short(): void
    {
        $this->artisan('make:admin', [
            '--name' => 'Admin Short',
            '--email' => 'short@viola-production.edu',
            '--password' => 'short',
        ])
            ->assertFailed()
            ->expectsOutputToContain('The password field must be at least 8 characters.');
    }
}
