<?php

namespace App\Http\Controllers;

use App\Services\IdHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParentViolationController extends Controller
{
    public function index(
        Request $request
    ): JsonResponse {
        $parent = $request->user();

        if (
            ! $parent ||
            $parent->role !== 'parent'
        ) {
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
                'violations' => [],
            ]);
        }

        $enrollment = $student->currentEnrollment;

        $violations =
            $enrollment?->violations()
                ->with([
                    'violationType',
                ])
                ->orderByDesc(
                    'incident_at'
                )
                ->orderByDesc('id')
                ->get()
                ?? collect();

        /*
         * Legacy rows remain readable until all cases have enrollment IDs.
         */
        if (! $enrollment) {
            $violations = $student->violations()
                ->with([
                    'violationType',
                ])
                ->orderByDesc(
                    'incident_at'
                )
                ->orderByDesc('id')
                ->get();
        }

        $violations = $violations->map(
            function (
                $violation
            ) {
                return [
                    'id' => IdHasher::encode($violation->id),

                    'type' => $violation
                        ->violationType
                        ?->name ??
                        'Violation',

                    'category' => $violation
                        ->violationType
                        ?->category,

                    'date' => $violation
                        ->incident_at
                        ?->format(
                            'M d, Y'
                        ) ??
                        'No date',

                    'description' => $violation->description,

                    'status' => match (
                        $violation->status
                    ) {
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

                    'rawStatus' => $violation->status,

                    'updatedAt' => $violation
                        ->updated_at
                        ?->toISOString(),

                    'createdAt' => $violation
                        ->created_at
                        ?->toISOString(),
                ];
            }
        )
            ->values();

        return response()->json([
            'children' => $childrenData,

            'student' => [
                'id' => IdHasher::encode($student->id),

                'enrollment_id' => $enrollment ? IdHasher::encode($enrollment->id) : null,

                'name' => trim(
                    $student->first_name.
                        ' '.
                        (
                            $student->middle_name
                                ? $student->middle_name.
                                    ' '
                                : ''
                        ).
                        $student->last_name
                ),

                'student_id' => $student->student_id,

                'grade' => $enrollment?->grade_level
                    ?? $student->grade_level,

                'section' => $enrollment?->section
                    ?? $student->section,
            ],

            'violations' => $violations,
        ]);
    }
}
