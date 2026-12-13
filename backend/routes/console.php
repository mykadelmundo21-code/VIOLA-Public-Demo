<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('accounts:purge-deactivated', function () {
    $purged = User::query()
        ->where('is_active', false)
        ->whereNotNull('deactivated_at')
        ->where('deactivated_at', '<=', now()->subDays(30))
        ->delete();

    $this->info("Permanently deleted {$purged} deactivated account(s).");
})->purpose('Permanently delete accounts deactivated for at least 30 days');

Schedule::command('accounts:purge-deactivated')->daily();

Artisan::command('make:admin
    {--name= : Full name of the administrator}
    {--email= : Unique email address for login}
    {--password= : Account password (at least 8 characters)}
    {--phone= : Contact phone number (optional)}
    {--role=guidance : Role for the account (guidance or teacher)}
    {--force-change-password : Require changing password upon first login}',
    function () {
        $this->info('');
        $this->info('===========================================================');
        $this->info('        VIOLA System - Initial Administrator Setup         ');
        $this->info('===========================================================');
        $this->comment('This command creates an initial administrative user for production.');
        $this->info('');

        // 1. Name
        $name = $this->option('name');
        if (! $name && $this->input->isInteractive()) {
            $name = $this->ask('Full Name');
        }
        while (empty(trim((string) $name))) {
            $this->error('The name field is required.');
            $name = $this->ask('Full Name');
        }

        // 2. Email
        $email = $this->option('email');
        if (! $email && $this->input->isInteractive()) {
            $email = $this->ask('Email Address');
        }
        $emailValidator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);
        while ($emailValidator->fails()) {
            foreach ($emailValidator->errors()->all() as $error) {
                $this->error($error);
            }
            $email = $this->ask('Email Address');
            $emailValidator = Validator::make(['email' => $email], [
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            ]);
        }

        // 3. Password
        $password = $this->option('password');
        if (! $password && $this->input->isInteractive()) {
            $password = $this->secret('Password (min 8 characters)');
            $confirmPassword = $this->secret('Confirm Password');

            while ($password !== $confirmPassword || strlen((string) $password) < 8) {
                if (strlen((string) $password) < 8) {
                    $this->error('The password must be at least 8 characters.');
                } elseif ($password !== $confirmPassword) {
                    $this->error('The password confirmation does not match.');
                }
                $password = $this->secret('Password (min 8 characters)');
                $confirmPassword = $this->secret('Confirm Password');
            }
        } elseif ($password) {
            $pwValidator = Validator::make(['password' => $password], [
                'password' => ['required', 'string', 'min:8'],
            ]);
            if ($pwValidator->fails()) {
                foreach ($pwValidator->errors()->all() as $error) {
                    $this->error($error);
                }

                return 1;
            }
        } else {
            $this->error('The --password option is required when running in non-interactive mode.');

            return 1;
        }

        // 4. Phone (Optional)
        $phone = $this->option('phone');
        if ($phone === null && $this->input->isInteractive() && ! $this->option('name')) {
            $phone = $this->ask('Contact Phone Number (optional)');
        }

        // 5. Role
        $role = $this->option('role') ?: 'guidance';
        if (! in_array($role, ['guidance', 'guidance_assistant', 'teacher'])) {
            $role = 'guidance';
        }

        // 6. Force password change on first login
        $mustChangePassword = $this->option('force-change-password');
        if (! $mustChangePassword && $this->input->isInteractive() && ! $this->option('name')) {
            $mustChangePassword = $this->confirm('Require password change upon first login?', false);
        }

        // 7. Create User via User Model
        $user = User::create([
            'name' => trim((string) $name),
            'email' => strtolower(trim((string) $email)),
            'password' => $password, // Automatically hashed via 'password' => 'hashed' in User model casts
            'role' => $role,
            'phone' => ! empty($phone) ? trim((string) $phone) : null,
            'email_verified_at' => now(),
            'dark_mode' => false,
            'notifications_enabled' => true,
            'case_updates' => true,
            'system_notifications' => true,
            'must_change_password' => (bool) $mustChangePassword,
        ]);

        $this->info('');
        $this->info('✓ User account created successfully!');
        $this->table(
            ['Field', 'Value'],
            [
                ['ID', (string) $user->id],
                ['Name', $user->name],
                ['Email', $user->email],
                ['Role', ucfirst($user->role).' ('.($user->role === 'guidance' ? 'Guidance Office Admin' : 'Teacher').')'],
                ['Phone', $user->phone ?? '—'],
                ['Email Verified', 'Yes ('.now()->format('Y-m-d H:i:s').')'],
                ['Must Change Password', $user->must_change_password ? 'Yes' : 'No'],
            ]
        );

        $this->info('The administrator can now log in at the VIOLA web portal.');
        $this->info('');

        return 0;
    }
)->purpose('Create a new administrative user for initial production setup');
