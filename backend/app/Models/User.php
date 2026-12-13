<?php

namespace App\Models;

use App\Services\IdHasher;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'email_verified_at',
        'profile_photo',
        'dark_mode',
        'notifications_enabled',
        'case_updates',
        'system_notifications',
        'must_change_password',
        'is_active',
        'deactivated_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public const ROLE_PERMISSIONS = [
        'guidance' => [
            'guidance.dashboard',
            'guidance.students',
            'guidance.violations',
            'guidance.assessments',
            'guidance.interventions',
            'guidance.archive',
            'guidance.reports',
            'guidance.accounts',
        ],
        'guidance_assistant' => [
            'guidance.dashboard',
            'guidance.students',
            'guidance.violations',
            'guidance.assessments',
            'guidance.interventions',
        ],
        'teacher' => [
            'teacher.dashboard',
            'teacher.students',
            'teacher.violations',
        ],
        'parent' => [
            'parent.dashboard',
            'parent.student',
            'parent.violations',
        ],
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'dark_mode' => 'boolean',
            'notifications_enabled' => 'boolean',
            'case_updates' => 'boolean',
            'system_notifications' => 'boolean',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    public function isGuidance(): bool
    {
        return in_array($this->role, ['guidance', 'guidance_assistant'], true);
    }

    public function hasPermission(string $permission): bool
    {
        $permissions = self::ROLE_PERMISSIONS[$this->role] ?? [];

        return in_array($permission, $permissions, true);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'teacher_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'teacher_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(
            Student::class,
            'parent_students',
            'parent_id',
            'student_id'
        )->withTimestamps();
    }

    /**
     * Generate a 24-hour cryptographically signed streaming URL for the user's profile photo.
     * Prevents filepath crawling by concealing physical storage locations and signing with HMAC SHA-256.
     */
    public function getProfilePhotoUrl(): ?string
    {
        if (! $this->profile_photo) {
            return null;
        }

        $token = substr(hash_hmac('sha256', $this->profile_photo, config('app.key')), 0, 16);
        $userParam = IdHasher::encode($this->id) ?? (string) $this->id;

        return URL::temporarySignedRoute(
            'media.stream',
            now()->addHours(24),
            [
                'user' => $userParam,
                'token' => $token,
            ]
        );
    }
}
