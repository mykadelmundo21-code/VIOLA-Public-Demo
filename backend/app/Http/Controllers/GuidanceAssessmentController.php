<?php

namespace App\Http\Controllers;

use App\Models\Intervention;
use App\Models\StudentEnrollment;
use App\Models\Violation;
use App\Services\Guidance\InterventionSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class GuidanceAssessmentController extends Controller
{
    public function suggestions(
        Request $request,
        InterventionSuggestionService $suggestionService
    ): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();

        $enrollments = StudentEnrollment::with([
            'student',
            'violations.violationType',
        ])
            ->where('school_year', $currentSchoolYear)
            ->where('status', 'active')
            ->get();

        $suggestions = collect();

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;

            if (! $student) {
                continue;
            }

            $violations = $enrollment->violations
                ->sortByDesc('incident_at')
                ->values();

            $violationCount = $violations->count();

            $latestViolation = $violations->first();

            if (! $latestViolation) {
                continue;
            }

            $relatedViolationCount = $this->countRelatedViolations($violations, $latestViolation);
            $recommendation = $suggestionService->forViolation(
                $latestViolation,
                $relatedViolationCount
            );

            $suggestions->push([
                'id' => \App\Services\IdHasher::encode($latestViolation->id),
                'enrollmentId' => \App\Services\IdHasher::encode($enrollment->id),
                'studentId' => $student->student_id,
                'studentName' => trim(
                    $student->first_name.' '.
                    ($student->middle_name
                        ? $student->middle_name.' '
                        : '').
                    $student->last_name
                ),
                'gradeLevel' => $enrollment->grade_level,
                'section' => $enrollment->section,
                'schoolYear' => $enrollment->school_year,
                'violationType' => $latestViolation->other_violation
                    ?: ($latestViolation->violationType?->name ?? 'Unknown'),
                'violationCount' => $violationCount,
                'reason' => $recommendation['reason'],
                'suggestedInterventionType' => $recommendation['type'],
                'suggestionBasis' => $recommendation['basis'],
                'createdAt' => $latestViolation->created_at?->toISOString(),
            ]);
        }

        return response()->json([
            'data' => $suggestions
                ->sortByDesc('createdAt')
                ->values(),
        ]);
    }

    public function review(
        Request $request,
        string $violationId,
        InterventionSuggestionService $suggestionService
    ): JsonResponse {
        $user = $request->user();

        if (! $user || ! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $decodedId = \App\Services\IdHasher::decode($violationId);
        if ($decodedId === null) {
            if ((app()->environment('testing') || ! config('app.strict_hashed_ids', true)) && is_numeric($violationId)) {
                $decodedId = (int) $violationId;
            }
        }

        if (! $decodedId) {
            return response()->json([
                'message' => 'Violation record not found.',
            ], 404);
        }

        $violation = Violation::with([
            'student',
            'enrollment.student',
            'violationType',
            'reportedBy',
        ])->find($decodedId);

        if (! $violation) {
            return response()->json([
                'message' => 'Violation record not found.',
            ], 404);
        }

        $enrollment = $violation->enrollment;
        $student = $enrollment?->student
            ?? $violation->student;

        if (! $student) {
            return response()->json([
                'message' => 'Student record not found.',
            ], 404);
        }

        $allViolations = Violation::with([
            'violationType',
            'reportedBy',
        ])
            ->where('enrollment_id', $violation->enrollment_id)
            ->orderByDesc('incident_at')
            ->orderByDesc('id')
            ->get()
            ->sort(function ($left, $right) {
                $severityOrder = [
                    'Third Level' => 0,
                    'Second Level' => 1,
                    'First Level' => 2,
                ];
                $leftCategory = $left->violationType?->category ?? '';
                $rightCategory = $right->violationType?->category ?? '';
                $leftRank = $severityOrder[$leftCategory] ?? 3;
                $rightRank = $severityOrder[$rightCategory] ?? 3;

                if ($leftRank !== $rightRank) {
                    return $leftRank <=> $rightRank;
                }

                $leftIncidentAt = $left->incident_at?->getTimestamp() ?? 0;
                $rightIncidentAt = $right->incident_at?->getTimestamp() ?? 0;

                return ($rightIncidentAt <=> $leftIncidentAt)
                    ?: ($right->id <=> $left->id);
            })
            ->values();

        $interventions = Intervention::with([
            'violation.violationType',
            'recordedBy',
        ])
            ->where('enrollment_id', $violation->enrollment_id)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $violationCount = $allViolations->count();

        $relatedViolationCount = $this->countRelatedViolations($allViolations, $violation);
        $recommendation = $suggestionService->forViolation(
            $violation,
            $relatedViolationCount
        );

        $studentName = trim(
            $student->first_name.' '.
            ($student->middle_name
                ? $student->middle_name.' '
                : '').
            $student->last_name
        );

        $violations = $allViolations
            ->map(function ($item) {
                return [
                    'id' => \App\Services\IdHasher::encode($item->id),
                    'violationType' => $item->other_violation
                        ?: ($item->violationType?->name ?? 'Unknown'),
                    'category' => $item->violationType?->category,
                    'incidentAt' => $item->incident_at?->format('M d, Y h:i A'),
                    'location' => $item->location,
                    'description' => $item->description,
                    'reportedBy' => $item->reportedBy?->name ?? 'Unknown',
                    'reportedByEmail' => $item->reportedBy?->email,
                    'status' => $item->status,
                ];
            })
            ->values();

        $interventionData = $interventions
            ->map(function ($item) {
                return [
                    'id' => \App\Services\IdHasher::encode($item->id),
                    'violationId' => \App\Services\IdHasher::encode($item->violation_id),
                    'violationType' => $item->violation?->violationType?->name ?? 'Unknown',
                    'interventionType' => $item->intervention_type,
                    'reason' => $item->reason,
                    'startDate' => $item->start_date?->format('M d, Y'),
                    'followUpDate' => $item->follow_up_date?->format('M d, Y'),
                    'status' => $item->status,
                    'parentContactRequired' => (bool) $item->parent_contact_required,
                    'parentContactMethod' => $item->parent_contact_method,
                    'parentContactStatus' => $item->parent_contact_status,
                    'assignedTo' => $item->recordedBy?->name ?? 'Guidance',
                    'notes' => $item->notes,
                    'createdAt' => $item->created_at?->format('M d, Y h:i A'),
                    'updatedAt' => $item->updated_at?->format('M d, Y h:i A'),
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'id' => \App\Services\IdHasher::encode($violation->id),

                'enrollmentId' => $enrollment ? \App\Services\IdHasher::encode($enrollment->id) : null,

                'student' => [
                    'id' => \App\Services\IdHasher::encode($student->id),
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
                ],

                'currentViolation' => [
                    'id' => \App\Services\IdHasher::encode($violation->id),
                    'violationType' => $violation->other_violation
                        ?: ($violation->violationType?->name ?? 'Unknown'),
                    'category' => $violation->violationType?->category,
                    'incidentAt' => $violation->incident_at?->format('M d, Y h:i A'),
                    'location' => $violation->location,
                    'description' => $violation->description,
                    'reportedBy' => $violation->reportedBy?->name ?? 'Unknown',
                    'reportedByEmail' => $violation->reportedBy?->email,
                    'status' => $violation->status,
                ],

                'violationCount' => $violationCount,

                'reason' => $recommendation['reason'],

                'suggestedInterventionType' => $recommendation['type'],

                'suggestionBasis' => $recommendation['basis'],

                'violations' => $violations,

                'interventions' => $interventionData,
            ],
        ]);
    }

    /**
     * Count reports for the same violation type, matching custom labels for "Others".
     *
     * @param  Collection<int, Violation>  $violations
     */
    private function countRelatedViolations(Collection $violations, Violation $target): int
    {
        $isOtherViolation = strcasecmp(
            trim((string) $target->violationType?->name),
            'Others'
        ) === 0;
        $targetCustomViolation = mb_strtolower(trim((string) $target->other_violation));

        return $violations->filter(function (Violation $candidate) use (
            $isOtherViolation,
            $target,
            $targetCustomViolation
        ): bool {
            if ((int) $candidate->violation_type_id !== (int) $target->violation_type_id) {
                return false;
            }

            if (! $isOtherViolation) {
                return true;
            }

            return $targetCustomViolation !== ''
                && mb_strtolower(trim((string) $candidate->other_violation)) === $targetCustomViolation;
        })->count();
    }
}
