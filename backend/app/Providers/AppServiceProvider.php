<?php

namespace App\Providers;

use App\Models\Intervention;
use App\Models\Notification;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Violation;
use App\Services\IdHasher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(10)->by('login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('login-account:'.hash('sha256', $email).'|'.$request->ip()),
            ];
        });

        RateLimiter::for('password-reset-request', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(10)->by('password-reset-ip:'.$request->ip()),
                Limit::perHour(3)->by('password-reset-email:'.hash('sha256', $email)),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(10)->by('password-reset-ip:'.$request->ip());
        });

        $resolveId = function (string $value, string $modelName) {
            $id = IdHasher::decode($value);

            // In testing environment or when strict mode is explicitly disabled, allow fallback to numeric ID
            if ($id === null) {
                if ((app()->environment('testing') || ! config('app.strict_hashed_ids', true)) && is_numeric($value)) {
                    $id = (int) $value;
                }
            }

            if (! $id) {
                abort(404, "Invalid or unresolvable {$modelName} identifier.");
            }

            return $id;
        };

        Route::bind('student', function (string $value) use ($resolveId) {
            $id = $resolveId($value, 'student');
            return Student::findOrFail($id);
        });

        Route::bind('violation', function (string $value) use ($resolveId) {
            $id = $resolveId($value, 'violation');
            return Violation::findOrFail($id);
        });

        Route::bind('intervention', function (string $value) use ($resolveId) {
            $id = $resolveId($value, 'intervention');
            return Intervention::findOrFail($id);
        });

        Route::bind('enrollment', function (string $value) use ($resolveId) {
            $id = $resolveId($value, 'enrollment');
            return StudentEnrollment::findOrFail($id);
        });

        Route::bind('notification', function (string $value) use ($resolveId) {
            $id = $resolveId($value, 'notification');
            return Notification::findOrFail($id);
        });
    }
}
