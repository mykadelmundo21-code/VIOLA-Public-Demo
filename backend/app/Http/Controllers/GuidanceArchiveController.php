<?php

namespace App\Http\Controllers;

use App\Models\Intervention;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Violation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuidanceArchiveController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->hasPermission('guidance.archive')) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        if ($request->query('view') === 'closed-cases') {
            return $this->closedCases();
        }

        $schoolYears = StudentEnrollment::query()
            ->whereNotNull('school_year')
            ->where('school_year', '!=', '')
            ->distinct()
            ->orderByDesc('school_year')
            ->pluck('school_year')
            ->values();

        $selectedSchoolYear = $request->query('school_year');

        if (! $selectedSchoolYear) {
            $selectedSchoolYear = $schoolYears->first();
        }

        if (! $selectedSchoolYear) {
            return response()->json([
                'data' => [],
                'schoolYears' => [],
                'schoolYearStats' => (object) [],
                'selectedSchoolYear' => null,
            ]);
        }

        $this->validateSchoolYear($selectedSchoolYear);

        $enrollmentCounts = StudentEnrollment::query()
            ->whereIn('school_year', $schoolYears)
            ->select('school_year', DB::raw('count(*) as total'))
            ->groupBy('school_year')
            ->pluck('total', 'school_year');

        $violationCounts = Violation::query()
            ->join('student_enrollments', 'violations.enrollment_id', '=', 'student_enrollments.id')
            ->whereIn('student_enrollments.school_year', $schoolYears)
            ->select('student_enrollments.school_year', DB::raw('count(*) as total'))
            ->groupBy('student_enrollments.school_year')
            ->pluck('total', 'student_enrollments.school_year');

        $interventionCounts = Intervention::query()
            ->join('student_enrollments', 'interventions.enrollment_id', '=', 'student_enrollments.id')
            ->whereIn('student_enrollments.school_year', $schoolYears)
            ->select('student_enrollments.school_year', DB::raw('count(*) as total'))
            ->groupBy('student_enrollments.school_year')
            ->pluck('total', 'student_enrollments.school_year');

        $schoolYearStats = [];
        foreach ($schoolYears as $sy) {
            $schoolYearStats[$sy] = [
                'students' => (int) ($enrollmentCounts[$sy] ?? 0),
                'violations' => (int) ($violationCounts[$sy] ?? 0),
                'interventions' => (int) ($interventionCounts[$sy] ?? 0),
            ];
        }

        $enrollments = StudentEnrollment::with('student')
            ->where('school_year', $selectedSchoolYear)
            ->get()
            ->sortBy([
                ['student.last_name', 'asc'],
                ['student.first_name', 'asc'],
            ]);

        $data = $enrollments->map(function (
            StudentEnrollment $enrollment
        ) {
            $student = $enrollment->student;

            $violationCount = Violation::query()
                ->where('enrollment_id', $enrollment->id)
                ->count();

            $interventionCount = Intervention::query()
                ->where('enrollment_id', $enrollment->id)
                ->count();

            $studentName = trim(
                ($student?->first_name ?? '').' '.
                ($student?->middle_name
                    ? $student->middle_name.' '
                    : '').
                ($student?->last_name ?? '')
            );

            return [
                'id' => \App\Services\IdHasher::encode($student?->id),
                'enrollmentId' => \App\Services\IdHasher::encode($enrollment->id),
                'studentId' => $student?->student_id ?? 'N/A',
                'studentName' => $studentName,
                'gradeLevel' => $enrollment->grade_level,
                'section' => $enrollment->section,
                'schoolYear' => $enrollment->school_year,
                'status' => $enrollment->status,
                'violationCount' => $violationCount,
                'interventionCount' => $interventionCount,
            ];
        });

        return response()->json([
            'data' => $data->values(),
            'schoolYears' => $schoolYears,
            'schoolYearStats' => $schoolYearStats,
            'selectedSchoolYear' => $selectedSchoolYear,
        ]);
    }

    private function closedCases(): JsonResponse
    {
        $cases = Violation::with([
            'enrollment.student',
            'student',
            'violationType',
            'interventions',
        ])
            ->where('status', 'closed')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (Violation $violation) {
                $enrollment = $violation->enrollment;
                $student = $enrollment?->student ?? $violation->student;
                $intervention = $violation->interventions->first();

                return [
                    'id' => \App\Services\IdHasher::encode($violation->id),
                    'studentId' => \App\Services\IdHasher::encode($student?->id),
                    'studentNumber' => $student?->student_id ?? 'N/A',
                    'studentName' => trim(
                        ($student?->first_name ?? '').' '.
                        ($student?->middle_name
                            ? $student->middle_name.' '
                            : '').
                        ($student?->last_name ?? '')
                    ),
                    'gradeLevel' => $enrollment?->grade_level
                        ?? $student?->grade_level,
                    'section' => $enrollment?->section
                        ?? $student?->section,
                    'schoolYear' => $enrollment?->school_year
                        ?? $student?->school_year,
                    'violationType' => $violation->violationType?->name
                        ?? 'Unknown Violation',
                    'incidentAt' => $violation->incident_at?->format('M d, Y'),
                    'closedAt' => $violation->updated_at?->format('M d, Y'),
                    'status' => $violation->status,
                    'interventionType' => $intervention?->intervention_type,
                    'interventionStatus' => $intervention?->status,
                ];
            })
            ->values();

        return response()->json([
            'data' => $cases,
        ]);
    }

    public function show(
        Request $request,
        Student $student
    ): JsonResponse {
        $user = $request->user();

        if (! $user || ! $user->hasPermission('guidance.archive')) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $schoolYear = $request->query('school_year');

        if (! $schoolYear) {
            $schoolYear = $student->school_year;
        }

        $this->validateSchoolYear($schoolYear);

        $enrollment = $student->enrollments()
            ->where('school_year', $schoolYear)
            ->with('teacher')
            ->first();

        if (! $enrollment) {
            return response()->json([
                'message' => 'The student does not belong to the selected school year.',
            ], 404);
        }

        $student->load([
            'parents',
        ]);

        $violations = Violation::query()
            ->with([
                'violationType',
                'reportedBy',
            ])
            ->where('enrollment_id', $enrollment->id)
            ->orderByDesc('incident_at')
            ->orderByDesc('id')
            ->get();

        $interventions = Intervention::query()
            ->with([
                'violation.violationType',
                'recordedBy',
            ])
            ->where('enrollment_id', $enrollment->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $studentName = trim(
            $student->first_name.' '.
            ($student->middle_name
                ? $student->middle_name.' '
                : '').
            $student->last_name
        );

        $violationData = $violations
            ->map(function ($violation) {
                return [
                    'id' => \App\Services\IdHasher::encode($violation->id),
                    'violationType' => $violation->violationType?->name
                        ?? 'Unknown Violation',
                    'category' => $violation->violationType?->category,
                    'incidentAt' => $violation->incident_at
                        ?->format('M d, Y h:i A'),
                    'location' => $violation->location,
                    'description' => $violation->description,
                    'reportedBy' => $violation->reportedBy?->name
                        ?? 'Unknown',
                    'status' => $violation->status,
                ];
            })
            ->values();

        $interventionData = $interventions
            ->map(function ($intervention) {
                return [
                    'id' => \App\Services\IdHasher::encode($intervention->id),

                    'violationId' => \App\Services\IdHasher::encode($intervention->violation_id),

                    'violationType' => $intervention->violation
                        ?->violationType?->name
                        ?? 'Unknown Violation',

                    'interventionType' => $intervention->intervention_type,

                    'reason' => $intervention->reason,

                    'startDate' => $intervention->start_date
                        ?->format('M d, Y'),

                    'followUpDate' => $intervention->follow_up_date
                        ?->format('M d, Y'),

                    'status' => $intervention->status,

                    'parentContactRequired' => (bool) $intervention
                        ->parent_contact_required,

                    'parentContactMethod' => $intervention
                        ->parent_contact_method,

                    'parentContactStatus' => $intervention
                        ->parent_contact_status,

                    'assignedTo' => $intervention->recordedBy?->name
                        ?? 'Guidance',

                    'notes' => $intervention->notes,

                    'createdAt' => $intervention->created_at
                        ?->format('M d, Y h:i A'),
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
                'student' => [
                    'id' => \App\Services\IdHasher::encode($student->id),

                    'studentId' => $student->student_id,

                    'name' => $studentName,

                    'firstName' => $student->first_name,

                    'middleName' => $student->middle_name,

                    'lastName' => $student->last_name,

                    'gradeLevel' => $enrollment->grade_level,

                    'section' => $enrollment->section,

                    'schoolYear' => $enrollment->school_year,

                    'status' => $enrollment->status,

                    'enrollmentId' => \App\Services\IdHasher::encode($enrollment->id),
                ],

                'teacher' => $enrollment->teacher
                    ? [
                        'id' => \App\Services\IdHasher::encode($enrollment->teacher->id),

                        'name' => $enrollment->teacher->name,

                        'email' => $enrollment->teacher->email,

                        'phone' => $enrollment->teacher->phone,
                    ]
                    : null,

                'parents' => $parents,

                'schoolYear' => $schoolYear,

                'violations' => $violationData,

                'interventions' => $interventionData,

                'violationCount' => $violationData->count(),

                'interventionCount' => $interventionData->count(),
            ],
        ]);
    }

    private function validateSchoolYear(string $schoolYear): void
    {
        if (! preg_match(
            '/^(\d{4})-(\d{4})$/',
            $schoolYear,
            $matches
        )) {
            abort(422, 'Invalid school year format.');
        }

        $startYear = (int) $matches[1];
        $endYear = (int) $matches[2];

        if ($endYear !== $startYear + 1) {
            abort(422, 'Invalid school year range.');
        }
    }
}
