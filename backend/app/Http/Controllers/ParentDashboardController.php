<?php

namespace App\Http\Controllers;

use App\Services\IdHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParentDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $parent = $request->user();

        if ($parent->role !== 'parent') {
            return response()->json([
                'message' => 'Only parent accounts can access this resource.',
            ], 403);
        }

        $validated = $request->validate([
            'student_id' => ['sometimes', 'string'],
        ]);

        $children = $parent->children()
            ->with('currentEnrollment')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('students.id')
            ->get();

        $childrenData = $children
            ->map(function ($child): array {
                $enrollment = $child->currentEnrollment;

                return [
                    'id' => IdHasher::encode($child->id),
                    'name' => trim(
                        $child->first_name.' '.
                        ($child->middle_name
                            ? $child->middle_name.' '
                            : '').
                        $child->last_name
                    ),
                    'student_id' => $child->student_id,
                    'grade' => $enrollment?->grade_level
                        ?? $child->grade_level,
                    'section' => $enrollment?->section
                        ?? $child->section,
                    'school_year' => $enrollment?->school_year
                        ?? $child->school_year,
                    'status' => $enrollment?->status
                        ?? $child->status,
                ];
            })
            ->values();

        $studentId = isset($validated['student_id'])
            ? IdHasher::decode($validated['student_id'])
            : null;

        $student = isset($validated['student_id'])
            ? $children->firstWhere('id', $studentId)
            : $children->first();

        if (isset($validated['student_id']) && ! $student) {
            return response()->json([
                'message' => 'The selected student is not linked to this parent account.',
            ], 404);
        }

        if (! $student) {
            return response()->json([
                'children' => [],
                'student' => null,
                'statistics' => [
                    'total_violations' => 0,
                    'under_review' => 0,
                    'resolved' => 0,
                ],
                'recent_violations' => [],
            ]);
        }

        $enrollment = $student->currentEnrollment;
        $violationsQuery = $enrollment
            ? $enrollment->violations()
            : $student->violations();
        $violations = $violationsQuery
            ->with('violationType')
            ->orderByDesc('incident_at')
            ->orderByDesc('id')
            ->get();

        $recentViolations = $violations
            ->take(5)
            ->map(function ($violation) {
                return [
                    'id' => IdHasher::encode($violation->id),
                    'type' => $violation->violationType?->name
                        ?? 'Violation',
                    'date' => $violation->incident_at
                        ? $violation->incident_at->format('M d, Y')
                        : 'No date',
                    'status' => match ($violation->status) {
                        'reported' => 'For Review',
                        'under_review' => 'Under Review',
                        'resolved' => 'Resolved',
                        'closed' => 'Closed',
                        default => ucfirst(
                            str_replace(
                                '_',
                                ' ',
                                $violation->status
                            )
                        ),
                    },
                ];
            })
            ->values();

        return response()->json([
            'children' => $childrenData,

            'student' => [
                'id' => IdHasher::encode($student->id),
                'enrollment_id' => $enrollment ? IdHasher::encode($enrollment->id) : null,
                'name' => trim(
                    $student->first_name.' '.
                    ($student->middle_name
                        ? $student->middle_name.' '
                        : '').
                    $student->last_name
                ),
                'student_id' => $student->student_id,
                'grade' => $enrollment?->grade_level
                    ?? $student->grade_level,
                'section' => $enrollment?->section
                    ?? $student->section,
                'school_year' => $enrollment?->school_year
                    ?? $student->school_year,
                'status' => $enrollment?->status
                    ?? $student->status,
            ],

            'statistics' => [
                'total_violations' => $violations->count(),

                'under_review' => $violations
                    ->whereIn('status', [
                        'reported',
                        'under_review',
                    ])
                    ->count(),

                'resolved' => $violations
                    ->whereIn('status', [
                        'resolved',
                        'closed',
                    ])
                    ->count(),
            ],

            'recent_violations' => $recentViolations,
        ]);
    }
}
