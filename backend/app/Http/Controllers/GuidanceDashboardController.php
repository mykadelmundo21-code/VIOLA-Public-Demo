<?php

namespace App\Http\Controllers;

use App\Models\StudentEnrollment;
use App\Services\IdHasher;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuidanceDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()?->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();

        /*
         * TOTAL ACTIVE STUDENTS (CURRENT SCHOOL YEAR)
         */
        $totalStudents = DB::table('student_enrollments')
            ->where('school_year', $currentSchoolYear)
            ->where('status', 'active')
            ->count();

        /*
         * ACTIVE VIOLATIONS
         *
         * Includes:
         * - reported
         * - under_review
         */
        $activeViolations = DB::table('violations')
            ->whereIn('status', [
                'reported',
                'under_review',
            ])
            ->count();

        /*
         * PENDING REVIEWS
         *
         * A newly reported violation is still
         * waiting for Guidance review.
         */
        $pendingReviews = DB::table('violations')
            ->where('status', 'reported')
            ->count();

        $pendingAssessments = DB::table('student_enrollments')
            ->join('students', 'student_enrollments.student_id', '=', 'students.id')
            ->where('student_enrollments.school_year', $currentSchoolYear)
            ->where('student_enrollments.status', 'active')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('violations')
                    ->whereColumn(
                        'violations.enrollment_id',
                        'student_enrollments.id'
                    );
            })
            ->count();

        $totalInterventions = DB::table('interventions')
            ->join(
                'violations',
                'interventions.violation_id',
                '=',
                'violations.id'
            )
            ->where('interventions.status', '!=', 'completed')
            ->where('violations.status', '!=', 'closed')
            ->count();

        $followups = DB::table('interventions')
            ->where('status', '!=', 'completed')
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<=', now()->toDateString())
            ->count();

        /*
         * RESOLVED VIOLATIONS
         */
        $resolvedViolations = DB::table('violations')
            ->whereIn('status', [
                'resolved',
                'closed',
            ])
            ->count();

        /*
         * VIOLATION DISTRIBUTION
         */
        $distribution = DB::table('violations')
            ->join(
                'violation_types',
                'violations.violation_type_id',
                '=',
                'violation_types.id'
            )
            ->select(
                'violation_types.category',
                'violation_types.name as violation_type',
                'violations.other_violation',
                DB::raw('COUNT(violations.id) as count')
            )
            ->groupBy(
                'violation_types.category',
                'violation_types.name',
                'violations.other_violation'
            )
            ->orderByDesc('count')
            ->get();
        $distribution = $distribution
            ->groupBy('category')
            ->map(function ($items, $category) {
                return [
                    'category' => $category,
                    'count' => (int) $items->sum('count'),
                    'violations' => $items->map(fn ($item) => [
                        'name' => $item->other_violation ?: $item->violation_type,
                        'count' => (int) $item->count,
                    ])->values(),
                ];
            })
            ->sortByDesc('count')
            ->values();

        /*
         * MONTHLY VIOLATION ACTIVITY
         */
        $monthExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', incident_at)"
            : "DATE_FORMAT(incident_at, '%Y-%m')";

        $monthlyActivity = DB::table('violations')
            ->join(
                'violation_types',
                'violations.violation_type_id',
                '=',
                'violation_types.id'
            )
            ->select(
                DB::raw("{$monthExpr} as month"),
                'violation_types.name as violation_type',
                'violations.other_violation',
                DB::raw('COUNT(violations.id) as count')
            )
            ->whereYear('incident_at', now()->year)
            ->groupBy(
                DB::raw($monthExpr),
                'violation_types.name',
                'violations.other_violation'
            )
            ->orderBy('month')
            ->orderByDesc('count')
            ->get()
            ->groupBy('month')
            ->map(function ($items, $month) {
                return [
                    'month' => Carbon::createFromFormat('!Y-m', $month)->format('F Y'),
                    'count' => (int) $items->sum('count'),
                    'violations' => $items->map(fn ($item) => [
                        'name' => $item->other_violation ?: $item->violation_type,
                        'count' => (int) $item->count,
                    ])->values(),
                ];
            })
            ->values();

        /*
         * RECENT VIOLATION REPORTS
         */
        $recentViolations = DB::table('violations')
            ->join(
                'student_enrollments',
                'violations.enrollment_id',
                '=',
                'student_enrollments.id'
            )
            ->join(
                'students',
                'student_enrollments.student_id',
                '=',
                'students.id'
            )
            ->join(
                'violation_types',
                'violations.violation_type_id',
                '=',
                'violation_types.id'
            )
            ->join(
                'users',
                'violations.reported_by',
                '=',
                'users.id'
            )
            ->select(
                'violations.id',
                'violations.incident_at',
                'violations.status',
                'violations.description',
                'students.student_id',
                'students.first_name',
                'students.middle_name',
                'students.last_name',
                'student_enrollments.school_year',
                'student_enrollments.grade_level',
                'student_enrollments.section',
                'violation_types.category',
                'violation_types.name as violation_name',
                'users.name as reported_by',
                'users.role as reported_by_role'
            )
            ->orderByDesc('violations.incident_at')
            ->orderByDesc('violations.id')
            ->limit(5)
            ->get()
            ->map(function ($violation) {

                $fullName = trim(
                    $violation->first_name.' '.
                    ($violation->middle_name
                        ? $violation->middle_name.' '
                        : '').
                    $violation->last_name
                );

                return [
                    'id' => IdHasher::encode($violation->id),
                    'student_id' => $violation->student_id,
                    'school_year' => $violation->school_year,
                    'grade_level' => $violation->grade_level,
                    'section' => $violation->section,
                    'student' => $fullName,
                    'type' => $violation->violation_name,
                    'category' => $violation->category,
                    'date' => $violation->incident_at,
                    'status' => $violation->status,
                    'description' => $violation->description,
                    'reported_by' => $violation->reported_by_role === 'guidance'
                        ? 'Guidance Office'
                        : $violation->reported_by,
                ];
            });

        /*
         * RESPONSE
         *
         * Matches GuidanceDashboard.tsx
         */
        return response()->json([
            'success' => true,

            'data' => [
                'total_students' => $totalStudents,

                'current_school_year' => $currentSchoolYear,

                'active_violations' => $activeViolations,

                'pending_reviews' => $pendingReviews,

                'pending_assessments' => $pendingAssessments,

                'total_interventions' => $totalInterventions,

                'resolved_violations' => $resolvedViolations,

                'followups' => $followups,

                'violation_distribution' => $distribution,

                'monthly_activity' => $monthlyActivity,

                'recent_violations' => $recentViolations,
            ],
        ]);
    }
}
