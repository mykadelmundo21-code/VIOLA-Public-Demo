<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Violation extends Model
{
    protected $fillable = [
        'student_id',
        'enrollment_id',
        'violation_type_id',
        'other_violation',
        'reported_by',
        'incident_at',
        'location',
        'description',
        'evidence_path',
        'status',
        'notify_adviser',
    ];

    protected $casts = [
        'incident_at' => 'datetime',
        'notify_adviser' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class);
    }

    public function violationType(): BelongsTo
    {
        return $this->belongsTo(
            ViolationType::class
        );
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reported_by'
        );
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(
            Intervention::class
        );
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(ViolationEvidence::class);
    }

    public function getReporterDisplayNameAttribute(): string
    {
        if ($this->reportedBy?->role === 'guidance') {
            return 'Guidance Office';
        }

        return $this->reportedBy?->name ?? 'Unknown';
    }
}
