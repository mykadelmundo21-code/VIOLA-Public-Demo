<?php

namespace App\Http\Controllers;

use App\Models\Intervention;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Services\IdHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuidanceStudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();

        $enrollments = StudentEnrollment::with('student')
            ->where('school_year', $currentSchoolYear)
            ->get()
            ->sortBy([
                ['student.last_name', 'asc'],
                ['student.first_name', 'asc'],
            ]);

        $students = $enrollments->map(function (StudentEnrollment $enrollment) {
            $student = $enrollment->student;

            if (! $student) {
                return null;
            }

            return [
                'id' => \App\Services\IdHasher::encode($student->id),
                'studentId' => $student->student_id,

                'name' => trim(
                    $student->first_name.' '.
                    ($student->middle_name
                        ? $student->middle_name.' '
                        : '').
                    $student->last_name
                ),

                'gradeLevel' => $enrollment->grade_level,
                'section' => $enrollment->section,
                'schoolYear' => $enrollment->school_year,
                'status' => $enrollment->status,
                'enrollmentId' => \App\Services\IdHasher::encode($enrollment->id),
            ];
        })->filter()->values();

        return response()->json([
            'data' => $students,
            'current_school_year' => $currentSchoolYear,
        ]);
    }

    public function missingAdvisers(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();
        $teachers = User::query()
            ->where('role', 'teacher')
            ->where('is_active', true)
            ->whereDoesntHave('enrollments', function ($query) use ($currentSchoolYear) {
                $query->where('school_year', $currentSchoolYear)
                    ->where('status', 'active');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone'])
            ->map(fn (User $teacher) => [
                'id' => \App\Services\IdHasher::encode($teacher->id),
                'name' => $teacher->name,
                'email' => $teacher->email,
                'phone' => $teacher->phone,
            ])
            ->values();

        return response()->json([
            'data' => $teachers,
            'count' => $teachers->count(),
            'current_school_year' => $currentSchoolYear,
        ]);
    }

    public function show(
        Request $request,
        Student $student
    ): JsonResponse {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();

        $enrollment = $student->enrollments()
            ->where('school_year', $currentSchoolYear)
            ->with('teacher')
            ->first()
            ?? $student->currentEnrollment;

        $student->load([
            'parents',
        ]);

        $interventions = Intervention::query()
            ->with([
                'violation.violationType',
                'recordedBy',
            ])
            ->when(
                $enrollment,
                fn ($query) => $query->where(
                    'enrollment_id',
                    $enrollment->id
                ),
                fn ($query) => $query->where(
                    'student_id',
                    $student->id
                )
            )
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $studentName = trim(
            $student->first_name.' '.
            ($student->middle_name
                ? $student->middle_name.' '
                : '').
            $student->last_name
        );

        $violations = Violation::query()
            ->with([
                'violationType',
                'reportedBy',
            ])
            ->when(
                $enrollment,
                fn ($query) => $query->where(
                    'enrollment_id',
                    $enrollment->id
                ),
                fn ($query) => $query->where(
                    'student_id',
                    $student->id
                )
            )
            ->orderByDesc('incident_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($violation) {
                return [
                    'id' => \App\Services\IdHasher::encode($violation->id),

                    'violationType' => $violation->violationType?->name
                        ?? 'Unknown Violation',

                    'category' => $violation->violationType?->category,

                    'incidentAt' => $violation->incident_at?->format(
                        'M d, Y h:i A'
                    ),

                    'location' => $violation->location,

                    'description' => $violation->description,

                    'reportedBy' => $violation->reportedBy?->name
                        ?? 'Unknown',

                    'reportedByEmail' => $violation->reportedBy?->email,

                    'status' => $violation->status,
                ];
            })
            ->values();

        $interventionData = $interventions
            ->map(function ($intervention) {
                return [
                    'id' => \App\Services\IdHasher::encode($intervention->id),

                    'violationId' => \App\Services\IdHasher::encode($intervention->violation_id),

                    'violationType' => $intervention
                        ->violation
                        ?->violationType
                        ?->name
                            ?? 'Unknown Violation',

                    'interventionType' => $intervention->intervention_type,

                    'reason' => $intervention->reason,

                    'startDate' => $intervention->start_date?->format(
                        'M d, Y'
                    ),

                    'followUpDate' => $intervention->follow_up_date?->format(
                        'M d, Y'
                    ),

                    'status' => $intervention->status,

                    'parentContactRequired' => (bool) $intervention
                        ->parent_contact_required,

                    'parentContactMethod' => $intervention
                        ->parent_contact_method,

                    'parentContactStatus' => $intervention
                        ->parent_contact_status,

                    'assignedTo' => $intervention
                        ->recordedBy
                        ?->name
                            ?? 'Guidance',

                    'notes' => $intervention->notes,

                    'createdAt' => $intervention->created_at?->format(
                        'M d, Y h:i A'
                    ),

                    'updatedAt' => $intervention->updated_at?->format(
                        'M d, Y h:i A'
                    ),
                ];
            })
            ->values();

        $parents = $student->parents
            ->where('role', 'parent')
            ->values()
            ->map(function ($parent) {
                return [
                    'id' => \App\Services\IdHasher::encode($parent->id),
                    'name' => $parent->name,
                    'email' => $parent->email,
                    'phone' => $parent->phone,
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'id' => \App\Services\IdHasher::encode($student->id),

                'enrollmentId' => $enrollment ? \App\Services\IdHasher::encode($enrollment->id) : null,

                'studentId' => $student->student_id,

                'name' => $studentName,

                'firstName' => $student->first_name,

                'middleName' => $student->middle_name,

                'lastName' => $student->last_name,

                'gradeLevel' => $enrollment?->grade_level
                    ?? $student->grade_level,

                'section' => $enrollment?->section
                    ?? $student->section,

                'schoolYear' => $enrollment?->school_year
                    ?? $student->school_year,

                'status' => $enrollment?->status
                    ?? $student->status,

                'teacher' => $enrollment?->teacher
                    ? [
                        'id' => \App\Services\IdHasher::encode($enrollment->teacher->id),

                        'name' => $enrollment->teacher->name,

                        'email' => $enrollment->teacher->email,

                        'phone' => $enrollment->teacher->phone,
                    ]
                    : null,

                'parents' => $parents,

                'violations' => $violations,

                'interventions' => $interventionData,

                'violationCount' => $violations->count(),

                'interventionCount' => $interventionData->count(),
            ],
        ]);
    }

    public function unlinkParent(
        Request $request,
        Student $student,
        string $parent
    ): JsonResponse {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->role !== 'guidance') {
            return response()->json([
                'message' => 'Only Guidance Heads can unlink parent accounts.',
            ], 403);
        }

        $parentId = IdHasher::decode($parent);

        if (
            $parentId === null &&
            (app()->environment('testing') || ! config('app.strict_hashed_ids', true)) &&
            is_numeric($parent)
        ) {
            $parentId = (int) $parent;
        }

        if (! $parentId) {
            return response()->json([
                'message' => 'The parent account could not be found.',
            ], 404);
        }

        $parentAccount = User::query()
            ->whereKey($parentId)
            ->where('role', 'parent')
            ->first();

        if (! $parentAccount) {
            return response()->json([
                'message' => 'The parent account could not be found.',
            ], 404);
        }

        $unlinked = DB::table('parent_students')
            ->where('student_id', $student->id)
            ->where('parent_id', $parentAccount->id)
            ->delete();

        if (! $unlinked) {
            return response()->json([
                'message' => 'This parent account is not linked to the student.',
            ], 404);
        }

        return response()->json([
            'message' => 'Parent account unlinked from this student. The account and its other student links were kept.',
        ]);
    }
}
