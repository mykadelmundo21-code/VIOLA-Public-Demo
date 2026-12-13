<?php

namespace App\Http\Controllers;

use App\Events\UserNotification;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Models\Violation;
use App\Models\ViolationType;
use App\Rules\CoherentNarrative;
use App\Services\IdHasher;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class TeacherViolationController extends Controller
{
    public function index(
        Request $request
    ): JsonResponse {
        $teacher = $request->user();

        if (! $teacher) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($teacher->role !== 'teacher') {
            return response()->json([
                'message' => 'Only teacher accounts can access violation history.',
            ], 403);
        }

        $violations = Violation::query()
            ->with([
                'student',
                'enrollment.student',
                'violationType',
                'reportedBy',
            ])
            ->where(function (Builder $query) use ($teacher): void {
                $query
                    ->where('reported_by', $teacher->id)
                    ->orWhere(function (Builder $sharedReports) use ($teacher): void {
                        $sharedReports
                            ->where('notify_adviser', true)
                            ->whereHas('reportedBy', function (Builder $reporter): void {
                                $reporter->whereIn('role', ['guidance', 'guidance_assistant']);
                            })
                            ->whereHas('enrollment', function (Builder $enrollment) use ($teacher): void {
                                $enrollment->where('teacher_id', $teacher->id);
                            });
                    });
            })
            ->orderByDesc(
                'incident_at'
            )
            ->orderByDesc('id')
            ->get()
            ->map(
                function (
                    Violation $violation
                ) {
                    $enrollment = $violation->enrollment;
                    $student = $enrollment?->student
                        ?? $violation->student;

                    $studentName =
                        $student
                            ? trim(
                                $student->first_name.
                                    ' '.
                                    (
                                        $student->middle_name
                                            ? $student->middle_name.
                                                ' '
                                            : ''
                                    ).
                                    $student->last_name
                            )
                            : 'Unknown Student';

                    return [
                        'id' => IdHasher::encode($violation->id),

                        'enrollmentId' => $violation->enrollment_id ? IdHasher::encode($violation->enrollment_id) : null,

                        'studentId' => $student?->student_id,

                        'studentName' => $studentName,

                        'gradeLevel' => $enrollment?->grade_level
                            ?? $student?->grade_level,

                        'section' => $enrollment?->section
                            ?? $student?->section,

                        'schoolYear' => $enrollment?->school_year
                            ?? $student?->school_year,

                        'violationType' => $violation
                            ->violationType
                            ?->name ??
                            'Unknown Violation',

                        'category' => $violation
                            ->violationType
                            ?->category,

                        'date' => $violation
                            ->incident_at
                            ?->format(
                                'M d, Y'
                            ),

                        'incidentAt' => $violation
                            ->incident_at
                            ?->format(
                                'Y-m-d H:i:s'
                            ),

                        'location' => $violation->location,

                        'description' => $violation->description,

                        'hasEvidence' => (bool) $violation->evidence_path,

                        'reportSource' => in_array($violation->reportedBy?->role, ['guidance', 'guidance_assistant'], true)
                            ? 'Guidance Office'
                            : 'You',

                        'status' => $violation->status,

                        'createdAt' => $violation
                            ->created_at
                            ?->toISOString(),

                        'updatedAt' => $violation
                            ->updated_at
                            ?->toISOString(),
                    ];
                }
            )
            ->values();

        return response()->json([
            'data' => $violations,
        ]);
    }

    public function students(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! in_array($user->role, ['teacher', 'guidance', 'guidance_assistant'])) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $currentSchoolYear = $this->currentSchoolYear();
        $isTeacher = $user->role === 'teacher';
        $search = '';

        $validated = $request->validate([
            'search' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],
        ]);
        $search = trim($validated['search']);

        if (mb_strlen($search) < 2) {
            return response()->json([
                'message' => 'Search must contain at least two characters.',
                'errors' => [
                    'search' => [
                        'Search must contain at least two characters.',
                    ],
                ],
            ], 422);
        }

        $enrollmentQuery = StudentEnrollment::query()
            ->where('school_year', $currentSchoolYear)
            ->where('status', 'active');

        if ($isTeacher) {
            $enrollmentQuery->with('student:id,first_name,middle_name,last_name');
        } else {
            $enrollmentQuery->with([
                'student:id,first_name,middle_name,last_name,student_id',
                'teacher:id,name',
            ]);
        }

        $searchTerms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

        $enrollmentQuery
            ->whereHas('student', function (Builder $query) use ($searchTerms, $isTeacher): void {
                $query->where('status', 'active');

                foreach ($searchTerms as $term) {
                    $escapedTerm = str_replace(
                        ['!', '%', '_'],
                        ['!!', '!%', '!_'],
                        $term
                    );
                    $pattern = '%'.$escapedTerm.'%';

                    $query->where(function (Builder $searchQuery) use ($pattern, $isTeacher): void {
                        $searchQuery
                            ->whereRaw("LOWER(first_name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(middle_name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(last_name) LIKE LOWER(?) ESCAPE '!'", [$pattern]);

                        if (! $isTeacher) {
                            $searchQuery->orWhereRaw(
                                "LOWER(student_id) LIKE LOWER(?) ESCAPE '!'",
                                [$pattern]
                            );
                        }
                    });
                }
            })
            ->orderBy('id')
            ->limit(20);

        $enrollments = $enrollmentQuery->get()
            ->map(
                function (
                    StudentEnrollment $enrollment
                ) use ($isTeacher) {
                    $student = $enrollment->student;

                    if (! $student) {
                        return null;
                    }

                    $studentName = trim(
                        $student->first_name.
                            ' '.
                            (
                                $student->middle_name
                                    ? $student->middle_name.
                                        ' '
                                    : ''
                            ).
                            $student->last_name
                    );

                    if ($isTeacher) {
                        return [
                            'enrollment_id' => IdHasher::encode($enrollment->id),
                            'name' => $studentName,
                            'grade_level' => $enrollment->grade_level,
                            'section' => $enrollment->section,
                        ];
                    }

                    return [
                        'id' => IdHasher::encode($enrollment->id),
                        'enrollment_id' => IdHasher::encode($enrollment->id),
                        'student_id' => $student->student_id,
                        'name' => $studentName,
                        'grade_level' => $enrollment->grade_level,
                        'section' => $enrollment->section,
                        'school_year' => $enrollment->school_year,
                        'teacher_name' => $enrollment->teacher?->name,
                    ];
                }
            )
            ->filter()
            ->values();

        return response()->json([
            'data' => $enrollments,
        ]);
    }

    public function types(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! in_array($user->role, ['teacher', 'guidance', 'guidance_assistant'])) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $types = ViolationType::where(
            'is_active',
            true
        )
            ->orderByRaw("
                CASE
                    WHEN LOWER(name) = 'others' THEN 1
                    ELSE 0
                END
            ")
            ->orderByRaw("
                CASE category
                    WHEN 'First Level' THEN 1
                    WHEN 'Second Level' THEN 2
                    WHEN 'Third Level' THEN 3
                    WHEN 'Bullying' THEN 4
                    WHEN 'School Policy' THEN 5
                    WHEN 'Other' THEN 6
                    ELSE 7
                END
            ")
            ->orderBy('name')
            ->get([
                'id',
                'category',
                'name',
            ])
            ->map(function ($type) {
                $type->requires_evidence = false;

                return $type;
            });

        return response()->json([
            'data' => $types,
        ]);
    }

    public function store(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! in_array($user->role, ['teacher', 'guidance', 'guidance_assistant'])) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        if ($request->has('enrollment_id')) {
            $rawEnrollmentId = $request->input('enrollment_id');
            $decoded = is_string($rawEnrollmentId) && ! ctype_digit($rawEnrollmentId)
                ? IdHasher::decode($rawEnrollmentId)
                : (is_numeric($rawEnrollmentId) ? (int) $rawEnrollmentId : null);

            if ($decoded !== null) {
                $request->merge(['enrollment_id' => $decoded]);
            }
        }

        $incidentAtLimit = now()->startOfMinute();

        $validated = $request->validate([
            'enrollment_id' => [
                'required',
                'integer',
                'exists:student_enrollments,id',
            ],

            'violation_type_id' => [
                'required',
                'integer',
                'exists:violation_types,id',
            ],

            'incident_at' => [
                'required',
                'date',
                'after_or_equal:'.$incidentAtLimit->copy()->subDays(7)->format('Y-m-d H:i:s'),
                'before_or_equal:'.$incidentAtLimit->format('Y-m-d H:i:s'),
            ],

            'location' => [
                'nullable',
                'string',
                'max:255',
            ],

            'description' => [
                'required',
                'string',
                new CoherentNarrative,
            ],

            'other_violation' => [
                'nullable',
                'string',
                'max:255',
            ],

            'evidence' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,mov,webm',
                'max:2048',
            ],

            'notify_adviser' => [
                'nullable',
                'boolean',
            ],
        ], [
            'incident_at.after_or_equal' => 'The incident date and time must be within the past 7 days.',
            'incident_at.before_or_equal' => 'The incident date and time cannot be in the future.',
        ]);

        $enrollment = StudentEnrollment::with(['student', 'teacher'])
            ->where('id', $validated['enrollment_id'])
            ->where('school_year', $this->currentSchoolYear())
            ->where('status', 'active')
            ->whereHas('student', function (Builder $query): void {
                $query->where('status', 'active');
            })
            ->first();
        $student = $enrollment?->student;

        if (! $enrollment || ! $student) {
            return response()->json([
                'message' => 'This student has no active enrollment for the current school year.',
            ], 422);
        }

        $violationType =
            ViolationType::where(
                'id',
                $validated[
                    'violation_type_id'
                ]
            )
                ->where(
                    'is_active',
                    true
                )
                ->first();

        if (! $violationType) {
            return response()->json([
                'message' => 'The selected violation type does not exist or is inactive.',
            ], 422);
        }

        $evidence = $request->file('evidence');

        $isOtherViolation = strcasecmp($violationType->name, 'Others') === 0;
        $otherViolation = trim($validated['other_violation'] ?? '');

        if ($isOtherViolation && $otherViolation === '') {
            return response()->json([
                'message' => 'Please specify the other violation.',
                'errors' => [
                    'other_violation' => [
                        'The other violation field is required when violation type is Others.',
                    ],
                ],
            ], 422);
        }

        $description = $validated['description'];

        if ($isOtherViolation) {
            $description = "Other violation: {$otherViolation}\n\n{$description}";
        }

        $evidencePath = null;

        try {
            $violation = DB::transaction(function () use (
                &$evidencePath,
                $evidence,
                $student,
                $enrollment,
                $violationType,
                $isOtherViolation,
                $otherViolation,
                $user,
                $validated,
                $description,
                $request
            ): Violation {
                if ($evidence) {
                    $evidencePath = $evidence->store('violation-evidence', 'local');

                    if (! $evidencePath) {
                        throw ValidationException::withMessages([
                            'evidence' => ['The supporting evidence could not be saved. Please try again.'],
                        ]);
                    }
                }

                return Violation::create([
                    'student_id' => $student->id,
                    'enrollment_id' => $enrollment->id,
                    'violation_type_id' => $violationType->id,
                    'other_violation' => $isOtherViolation ? $otherViolation : null,
                    'evidence_path' => $evidencePath,
                    'reported_by' => $user->id,
                    'incident_at' => Carbon::parse(
                        $validated['incident_at'],
                        config('app.timezone')
                    ),
                    'location' => $validated['location'] ?? null,
                    'description' => $description,
                    'status' => 'reported',
                    'notify_adviser' => $user->isGuidance()
                        ? $request->boolean('notify_adviser', false)
                        : true,
                ]);
            });
        } catch (Throwable $exception) {
            if ($evidencePath) {
                Storage::disk('local')->delete($evidencePath);
            }

            throw $exception;
        }

        $violation->load([
            'student',
            'enrollment',
            'violationType',
            'reportedBy',
        ]);

        $studentName =
            trim(
                $student->first_name.
                    ' '.
                    (
                        $student->middle_name
                            ? $student->middle_name.
                                ' '
                            : ''
                    ).
                    $student->last_name
            );

        $violationName = $violationType->name;

        $incidentDate =
            $violation->incident_at
                ?->format('M d, Y h:i A') ??
            'Not specified';

        $location =
            $violation->location ??
            'Not specified';

        $description =
            $violation->description;

        $isGuidance = $user->isGuidance();
        $reporterDisplayName = $isGuidance
            ? 'Guidance Office'
            : ($user->name ?? 'Teacher');

        /*
         * ========================================================
         * NOTIFICATIONS
         * ========================================================
         */

        if ($isGuidance) {
            /*
             * ----------------------------------------------------
             * REPORTED BY GUIDANCE:
             * 1. Notify Student's Advisory Teacher (Web + Email) IF opted in
             * 2. Notify Other Guidance Counselors (Web)
             * 3. Notify Parents (Web + Email)
             * ----------------------------------------------------
             */

            // 1. Advisory Teacher (Only if student opted in to inform adviser)
            $advisoryTeacher = $enrollment->teacher;

            if ($advisoryTeacher && $violation->notify_adviser) {
                UserNotification::dispatch(
                    userId: (int) $advisoryTeacher->id,
                    title: 'New violation report',
                    message: "A {$violationName} violation involving your advisory student {$studentName} has been reported directly to the Guidance Office.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($advisoryTeacher->email) {
                    try {
                        Mail::send([], [], function ($mail) use (
                            $advisoryTeacher,
                            $studentName,
                            $student,
                            $violationName,
                            $incidentDate,
                            $location,
                            $description,
                            $reporterDisplayName
                        ) {
                            $mail
                                ->to($advisoryTeacher->email)
                                ->subject(
                                    'VIOLA - Student Violation Report'
                                )
                                ->html(
                                    '
                                    <div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f3f4f6;color:#111827;">
                                        <div style="background:#1f2937;padding:25px;text-align:center;border-radius:12px 12px 0 0;">
                                            <div style="display:inline-block;background:#ffffff;color:#b91c1c;font-size:32px;font-weight:bold;padding:12px 18px;border-radius:10px;">V</div>
                                            <h1 style="color:#ffffff;margin:15px 0 0;">VIOLA</h1>
                                        </div>

                                        <div style="background:#ffffff;padding:30px;border:1px solid #e5e7eb;">
                                            <p style="color:#b91c1c;font-size:13px;font-weight:bold;">
                                                DIRECT VIOLATION REPORT
                                            </p>

                                            <h2 style="color:#111827;">
                                                Student violation reported to Guidance Office
                                            </h2>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                A violation report involving your advisory student
                                                <strong style="color:#111827;">
                                                    '.e($studentName).'
                                                </strong>
                                                has been logged directly with the
                                                <strong style="color:#111827;">
                                                    '.e($reporterDisplayName).'
                                                </strong>.
                                            </p>

                                            <div style="background:#f9fafb;border:1px solid #e5e7eb;padding:20px;margin:25px 0;border-radius:10px;">
                                                <p style="color:#6b7280;margin:0 0 6px;">Student</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($studentName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Student ID</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($student->student_id ?? 'Not specified').'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Grade & Section</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e(($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified')).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Violation</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($violationName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Date & Time</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($incidentDate).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Location</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($location).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Description</p>
                                                <p style="color:#111827;margin:0 0 16px;line-height:1.6;">
                                                    '.e($description).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Reported By</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($reporterDisplayName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Current Status</p>
                                                <p style="color:#b91c1c;font-weight:bold;margin:0;">
                                                    For Review
                                                </p>
                                            </div>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                Please log in to the VIOLA portal for more details.
                                            </p>

                                            <p style="color:#9ca3af;font-size:12px;text-align:center;margin-top:30px;">
                                                VIOLA • An Intelligent Student Violation Monitoring
                                            </p>
                                        </div>
                                    </div>
                                    '
                                );
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            'VIOLA adviser violation report email failed.',
                            [
                                'violation_id' => $violation->id,
                                'teacher_id' => $advisoryTeacher->id,
                                'exception_class' => $e::class,
                            ]
                        );
                    }
                }
            }

            // 2. Other Guidance Counselors
            $otherGuidanceUsers = User::whereIn('role', ['guidance', 'guidance_assistant'])
                ->where('id', '!=', $user->id)
                ->get();

            foreach ($otherGuidanceUsers as $otherGuidance) {
                UserNotification::dispatch(
                    userId: (int) $otherGuidance->id,
                    title: 'New violation report',
                    message: "{$studentName} has a new {$violationName} violation report logged directly with the Guidance Office.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($otherGuidance->role === 'guidance_assistant' && $otherGuidance->email) {
                    $this->sendGuidanceAssistantViolationEmail(
                        $otherGuidance,
                        $violation,
                        $student,
                        $studentName,
                        $violationName,
                        $incidentDate,
                        $location,
                        $description,
                    );
                }
            }

            // 3. Parents
            $parentIds = DB::table('parent_students')
                ->where('student_id', $student->id)
                ->pluck('parent_id');

            $parentUsers = User::whereIn('id', $parentIds)
                ->where('role', 'parent')
                ->get();

            foreach ($parentUsers as $parent) {
                $parentName = $parent->name ?? 'Parent/Guardian';

                UserNotification::dispatch(
                    userId: (int) $parent->id,
                    title: 'New violation report',
                    message: "A {$violationName} violation involving {$studentName} has been reported directly to the Guidance Office and is currently for review.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($parent->email) {
                    try {
                        Mail::send([], [], function ($mail) use (
                            $parent,
                            $parentName,
                            $studentName,
                            $student,
                            $violationName,
                            $incidentDate,
                            $location,
                            $description,
                            $reporterDisplayName
                        ) {
                            $mail
                                ->to($parent->email)
                                ->subject(
                                    'VIOLA - New Violation Report'
                                )
                                ->html(
                                    '
                                    <div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f3f4f6;color:#111827;">
                                        <div style="background:#1f2937;padding:25px;text-align:center;border-radius:12px 12px 0 0;">
                                            <div style="display:inline-block;background:#ffffff;color:#b91c1c;font-size:32px;font-weight:bold;padding:12px 18px;border-radius:10px;">V</div>
                                            <h1 style="color:#ffffff;margin:15px 0 0;">VIOLA</h1>
                                        </div>

                                        <div style="background:#ffffff;padding:30px;border:1px solid #e5e7eb;">
                                            <p style="color:#b91c1c;font-size:13px;font-weight:bold;">
                                                NEW VIOLATION REPORT
                                            </p>

                                            <h2 style="color:#111827;">
                                                Dear '.e($parentName).',
                                            </h2>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                A violation involving your child has been reported directly to the
                                                <strong style="color:#111827;">'.e($reporterDisplayName).'</strong>
                                                and is currently
                                                <strong style="color:#b91c1c;">For Review</strong>.
                                            </p>

                                            <div style="background:#f9fafb;border:1px solid #e5e7eb;padding:20px;margin:25px 0;border-radius:10px;">
                                                <p style="color:#6b7280;margin:0 0 6px;">Student</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($studentName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Student ID</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($student->student_id ?? 'Not specified').'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Grade & Section</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e(($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified')).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Violation</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($violationName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Date & Time</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($incidentDate).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Location</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($location).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Description</p>
                                                <p style="color:#111827;margin:0 0 16px;line-height:1.6;">
                                                    '.e($description).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Reported By</p>
                                                <p style="color:#111827;font-weight:bold;margin:0;">
                                                    '.e($reporterDisplayName).'
                                                </p>
                                            </div>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                Please log in to the VIOLA portal for more information.
                                            </p>

                                            <p style="color:#9ca3af;font-size:12px;text-align:center;margin-top:30px;">
                                                VIOLA • An Intelligent Student Violation Monitoring
                                            </p>
                                        </div>
                                    </div>
                                    '
                                );
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            'VIOLA parent direct violation report email failed.',
                            [
                                'violation_id' => $violation->id,
                                'parent_id' => $parent->id,
                                'exception_class' => $e::class,
                            ]
                        );
                    }

                }
            }
        } else {
            /*
             * ----------------------------------------------------
             * REPORTED BY TEACHER:
             * 1. Notify Guidance Office (Web + Email)
             * 2. Notify Parents (Web + Email)
             * ----------------------------------------------------
             */

            $guidanceUsers =
                User::whereIn(
                    'role',
                    ['guidance', 'guidance_assistant']
                )->get();

            foreach (
                $guidanceUsers as $guidance
            ) {
                UserNotification::dispatch(
                    userId: (int) $guidance->id,
                    title: 'New violation report',
                    message: "{$studentName} has a new {$violationName} violation report.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($guidance->email) {
                    try {
                        Mail::send([], [], function ($mail) use (
                            $guidance,
                            $studentName,
                            $student,
                            $violationName,
                            $incidentDate,
                            $location,
                            $description,
                            $reporterDisplayName
                        ) {
                            $mail
                                ->to($guidance->email)
                                ->subject(
                                    'VIOLA - New Violation Report'
                                )
                                ->html(
                                    '
                                    <div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f3f4f6;color:#111827;">
                                        <div style="background:#1f2937;padding:25px;text-align:center;border-radius:12px 12px 0 0;">
                                            <div style="display:inline-block;background:#ffffff;color:#b91c1c;font-size:32px;font-weight:bold;padding:12px 18px;border-radius:10px;">V</div>
                                            <h1 style="color:#ffffff;margin:15px 0 0;">VIOLA</h1>
                                        </div>

                                        <div style="background:#ffffff;padding:30px;border:1px solid #e5e7eb;">
                                            <p style="color:#b91c1c;font-size:13px;font-weight:bold;">
                                                NEW VIOLATION REPORT
                                            </p>

                                            <h2 style="color:#111827;">
                                                A violation has been reported
                                            </h2>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                A new violation report involving
                                                <strong style="color:#111827;">
                                                    '.e($studentName).'
                                                </strong>
                                                has been submitted by
                                                <strong style="color:#111827;">
                                                    '.e($reporterDisplayName).'
                                                </strong>.
                                            </p>

                                            <div style="background:#f9fafb;border:1px solid #e5e7eb;padding:20px;margin:25px 0;border-radius:10px;">
                                                <p style="color:#6b7280;margin:0 0 6px;">Student</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($studentName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Student ID</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($student->student_id ?? 'Not specified').'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Grade & Section</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e(($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified')).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Violation</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($violationName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Date & Time</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($incidentDate).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Location</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($location).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Description</p>
                                                <p style="color:#111827;margin:0 0 16px;line-height:1.6;">
                                                    '.e($description).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Current Status</p>
                                                <p style="color:#b91c1c;font-weight:bold;margin:0;">
                                                    For Review
                                                </p>
                                            </div>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                Please log in to the VIOLA portal to review this violation report.
                                            </p>

                                            <p style="color:#9ca3af;font-size:12px;text-align:center;margin-top:30px;">
                                                VIOLA • An Intelligent Student Violation Monitoring
                                            </p>
                                        </div>
                                    </div>
                                    '
                                );
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            'VIOLA guidance violation report email failed.',
                            [
                                'violation_id' => $violation->id,
                                'guidance_id' => $guidance->id,
                                'exception_class' => $e::class,
                            ]
                        );
                    }
                }
            }

            // Advisory Teacher (Notify the student's class adviser if reported by another teacher)
            $advisoryTeacher = $enrollment->teacher;

            if ($advisoryTeacher && (int) $advisoryTeacher->id !== (int) $user->id) {
                UserNotification::dispatch(
                    userId: (int) $advisoryTeacher->id,
                    title: 'New violation report',
                    message: "A {$violationName} violation involving your advisory student {$studentName} has been submitted by {$reporterDisplayName}.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($advisoryTeacher->email) {
                    try {
                        Mail::send([], [], function ($mail) use (
                            $advisoryTeacher,
                            $studentName,
                            $student,
                            $violationName,
                            $incidentDate,
                            $location,
                            $description,
                            $reporterDisplayName
                        ) {
                            $mail
                                ->to($advisoryTeacher->email)
                                ->subject(
                                    'VIOLA - Student Violation Report'
                                )
                                ->html(
                                    '
                                    <div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f3f4f6;color:#111827;">
                                        <div style="background:#1f2937;padding:25px;text-align:center;border-radius:12px 12px 0 0;">
                                            <div style="display:inline-block;background:#ffffff;color:#b91c1c;font-size:32px;font-weight:bold;padding:12px 18px;border-radius:10px;">V</div>
                                            <h1 style="color:#ffffff;margin:15px 0 0;">VIOLA</h1>
                                        </div>

                                        <div style="background:#ffffff;padding:30px;border:1px solid #e5e7eb;">
                                            <p style="color:#b91c1c;font-size:13px;font-weight:bold;">
                                                STUDENT VIOLATION REPORT
                                            </p>

                                            <h2 style="color:#111827;">
                                                Violation report for your advisory student
                                            </h2>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                A violation report involving your advisory student
                                                <strong style="color:#111827;">
                                                    '.e($studentName).'
                                                </strong>
                                                has been submitted by
                                                <strong style="color:#111827;">
                                                    '.e($reporterDisplayName).'
                                                </strong>
                                                and sent to the Guidance Office for review.
                                            </p>

                                            <div style="background:#f9fafb;border:1px solid #e5e7eb;padding:20px;margin:25px 0;border-radius:10px;">
                                                <p style="color:#6b7280;margin:0 0 6px;">Student</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($studentName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Student ID</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($student->student_id ?? 'Not specified').'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Grade & Section</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e(($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified')).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Violation</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($violationName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Date & Time</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($incidentDate).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Location</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($location).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Description</p>
                                                <p style="color:#111827;margin:0 0 16px;line-height:1.6;">
                                                    '.e($description).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Reported By</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($reporterDisplayName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Current Status</p>
                                                <p style="color:#b91c1c;font-weight:bold;margin:0;">
                                                    For Review
                                                </p>
                                            </div>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                Please log in to the VIOLA portal for more details.
                                            </p>

                                            <p style="color:#9ca3af;font-size:12px;text-align:center;margin-top:30px;">
                                                VIOLA • An Intelligent Student Violation Monitoring
                                            </p>
                                        </div>
                                    </div>
                                    '
                                );
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            'VIOLA adviser violation report notification email failed.',
                            [
                                'violation_id' => $violation->id,
                                'teacher_id' => $advisoryTeacher->id,
                                'exception_class' => $e::class,
                            ]
                        );
                    }
                }
            }

            // Parents
            $parentIds =
                DB::table(
                    'parent_students'
                )
                    ->where(
                        'student_id',
                        $student->id
                    )
                    ->pluck(
                        'parent_id'
                    );

            $parentUsers =
                User::whereIn(
                    'id',
                    $parentIds
                )
                    ->where(
                        'role',
                        'parent'
                    )
                    ->get();

            foreach (
                $parentUsers as $parent
            ) {
                $parentName =
                    $parent->name ??
                    'Parent/Guardian';

                UserNotification::dispatch(
                    userId: (int) $parent->id,
                    title: 'New violation report',
                    message: "A {$violationName} violation involving {$studentName} has been reported and is currently for review by the Guidance Office.",
                    type: 'violation',
                    violationId: (int) $violation->id,
                    status: 'reported',
                );

                if ($parent->email) {
                    try {
                        Mail::send([], [], function ($mail) use (
                            $parent,
                            $parentName,
                            $studentName,
                            $student,
                            $violationName,
                            $incidentDate,
                            $location,
                            $description,
                            $reporterDisplayName
                        ) {
                            $mail
                                ->to($parent->email)
                                ->subject(
                                    'VIOLA - New Violation Report'
                                )
                                ->html(
                                    '
                                    <div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f3f4f6;color:#111827;">
                                        <div style="background:#1f2937;padding:25px;text-align:center;border-radius:12px 12px 0 0;">
                                            <div style="display:inline-block;background:#ffffff;color:#b91c1c;font-size:32px;font-weight:bold;padding:12px 18px;border-radius:10px;">V</div>
                                            <h1 style="color:#ffffff;margin:15px 0 0;">VIOLA</h1>
                                        </div>

                                        <div style="background:#ffffff;padding:30px;border:1px solid #e5e7eb;">
                                            <p style="color:#b91c1c;font-size:13px;font-weight:bold;">
                                                NEW VIOLATION REPORT
                                            </p>

                                            <h2 style="color:#111827;">
                                                Dear '.e($parentName).',
                                            </h2>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                A violation involving your child has been reported and is currently
                                                <strong style="color:#b91c1c;">For Review</strong>
                                                by the Guidance Office.
                                            </p>

                                            <div style="background:#f9fafb;border:1px solid #e5e7eb;padding:20px;margin:25px 0;border-radius:10px;">
                                                <p style="color:#6b7280;margin:0 0 6px;">Student</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($studentName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Student ID</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($student->student_id ?? 'Not specified').'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Grade & Section</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e(($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified')).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Violation</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($violationName).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Date & Time</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($incidentDate).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Location</p>
                                                <p style="color:#111827;font-weight:bold;margin:0 0 16px;">
                                                    '.e($location).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Description</p>
                                                <p style="color:#111827;margin:0 0 16px;line-height:1.6;">
                                                    '.e($description).'
                                                </p>

                                                <p style="color:#6b7280;margin:0 0 6px;">Reported By</p>
                                                <p style="color:#111827;font-weight:bold;margin:0;">
                                                    '.e($reporterDisplayName).'
                                                </p>
                                            </div>

                                            <p style="color:#6b7280;line-height:1.6;">
                                                Please log in to the VIOLA portal for more information.
                                            </p>

                                            <p style="color:#9ca3af;font-size:12px;text-align:center;margin-top:30px;">
                                                VIOLA • An Intelligent Student Violation Monitoring
                                            </p>
                                        </div>
                                    </div>
                                    '
                                );
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            'VIOLA parent violation report email failed.',
                            [
                                'violation_id' => $violation->id,
                                'parent_id' => $parent->id,
                                'exception_class' => $e::class,
                            ]
                        );
                    }
                }
            }
        }

        return response()->json([
            'message' => 'Violation report submitted successfully.',

            'data' => [
                'id' => IdHasher::encode($violation->id),

                'studentId' => $violation
                    ->student
                    ?->student_id,

                'studentName' => $violation->student
                        ? trim(
                            $violation->student->first_name.
                                ' '.
                                (
                                    $violation->student->middle_name
                                        ? $violation->student->middle_name.
                                            ' '
                                        : ''
                                ).
                                $violation->student->last_name
                        )
                        : 'Unknown Student',

                'violationType' => $violation
                    ->violationType
                    ?->name,

                'date' => $violation
                    ->incident_at
                    ?->format(
                        'M d, Y'
                    ),

                'description' => $violation->description,

                'reportedBy' => $reporterDisplayName,

                'status' => $violation->status,

                'notifyAdviser' => (bool) $violation->notify_adviser,
            ],
        ], 201);
    }

    private function sendGuidanceAssistantViolationEmail(
        User $assistant,
        Violation $violation,
        Student $student,
        string $studentName,
        string $violationName,
        string $incidentDate,
        string $location,
        string $description,
    ): void {
        try {
            Mail::send(
                'emails.violation-status-updated',
                [
                    'studentName' => $studentName,
                    'violationName' => $violationName,
                    'statusLabel' => 'Reported',
                    'emailTitle' => 'New Violation Report',
                    'emailLabel' => 'New Violation Report',
                    'introMessage' => 'A new violation report was submitted to the Guidance Office.',
                    'bodyMessage' => 'Please log in to the VIOLA portal to review the report.',
                    'additionalDetails' => [
                        'Student ID' => $student->student_id ?? 'Not specified',
                        'Grade & Section' => ($student->grade_level ?? 'Not specified').' - '.($student->section ?? 'Not specified'),
                        'Date & Time' => $incidentDate,
                        'Location' => $location,
                        'Description' => $description,
                        'Report ID' => (string) $violation->id,
                    ],
                ],
                function ($mail) use ($assistant): void {
                    $mail
                        ->to($assistant->email)
                        ->subject('VIOLA - New Violation Report');
                }
            );
        } catch (\Throwable $exception) {
            Log::error('VIOLA guidance assistant violation report email failed.', [
                'violation_id' => $violation->id,
                'assistant_id' => $assistant->id,
                'exception_class' => $exception::class,
            ]);
        }
    }

    private function currentSchoolYear(): string
    {
        return StudentEnrollment::currentSchoolYear();
    }
}
