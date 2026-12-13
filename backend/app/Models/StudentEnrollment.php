<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentEnrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'school_year',
        'grade_level',
        'section',
        'teacher_id',
        'status',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function violations(): HasMany
    {
        return $this->hasMany(Violation::class, 'enrollment_id');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class, 'enrollment_id');
    }

    public static function currentSchoolYear(): string
    {
        // Optional override if explicitly configured
        $configured = config('app.current_school_year');
        if (! empty($configured) && is_string($configured)) {
            return trim($configured);
        }

        $now = now(config('app.timezone', 'Asia/Manila'));
        $calendarStartYear = $now->month >= 6
            ? $now->year
            : $now->year - 1;
        $expectedSchoolYear = $calendarStartYear.'-'.($calendarStartYear + 1);

        try {
            // Find all distinct school year records in the database
            $existingYears = static::query()
                ->whereNotNull('school_year')
                ->where('school_year', '!=', '')
                ->distinct()
                ->pluck('school_year');

            // 1. If an existing school year in DB matches the expected calendar school year, use it
            if ($existingYears->contains($expectedSchoolYear)) {
                return $expectedSchoolYear;
            }

            // 2. Check if any existing school year record encompasses the current date
            foreach ($existingYears as $sy) {
                if (preg_match('/^(\d{4})-(\d{4})$/', $sy, $matches)) {
                    $startY = (int) $matches[1];
                    $endY = (int) $matches[2];

                    if ($endY === $startY + 1) {
                        $periodStart = $now->copy()->setDate($startY, 6, 1)->startOfDay();
                        $periodEnd = $now->copy()->setDate($endY, 5, 31)->endOfDay();

                        if ($now->between($periodStart, $periodEnd)) {
                            return $sy;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // If database is not ready, fall back to expected calendar year
        }

        // 3. Fall back to expected calendar year based on current date
        return $expectedSchoolYear;
    }
}
