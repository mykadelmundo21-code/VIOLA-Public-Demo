<?php

namespace App\Http\Controllers;

use App\Events\UserNotification;
use App\Models\Intervention;
use App\Models\InterventionHistory;
use App\Models\Violation;
use App\Models\ViolationEvidence;
use App\Services\IdHasher;
use App\Services\SemaphoreService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class GuidanceInterventionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $query = Intervention::with([
            'enrollment.student',
            'violation.violationType',
            'recordedBy',
        ]);

        if (! $request->boolean('include_completed')) {
            $query->where('status', '!=', 'completed');
        }

        if (! $request->boolean('include_closed')) {
            $query->whereHas('violation', function ($query) {
                $query->where('status', '!=', 'closed');
            });
        }

        $interventions = $query
            ->latest()
            ->get()
            ->map(function ($intervention) {
                $student = $intervention->enrollment?->student
                    ?? $intervention->student;
                $violation = $intervention->violation;

                return [
                    'id' => IdHasher::encode($intervention->id),

                    'enrollmentId' => IdHasher::encode($intervention->enrollment_id),

                    'violationId' => IdHasher::encode($intervention->violation_id),

                    'studentId' => $student?->student_id,

                    'studentName' => $student
                        ? trim(
                            $student->first_name.' '.
                            ($student->middle_name
                                ? $student->middle_name.' '
                                : '').
                            $student->last_name
                        )
                        : 'Unknown Student',

                    'gradeLevel' => $intervention->enrollment?->grade_level
                        ?? $student?->grade_level,

                    'section' => $intervention->enrollment?->section
                        ?? $student?->section,

                    'schoolYear' => $intervention->enrollment?->school_year
                        ?? $student?->school_year,

                    'violationType' => $violation?->violationType?->name
                        ?? 'Unknown',

                    'gradeLevel' => $intervention->enrollment?->grade_level
                        ?? $student?->grade_level,

                    'interventionType' => $intervention->intervention_type,

                    'reason' => $intervention->reason,

                    'startDate' => $intervention->start_date?->format('Y-m-d'),

                    'followUpDate' => $intervention->follow_up_date?->format('Y-m-d'),

                    'assignedTo' => $intervention->recordedBy?->name
                        ?? 'Guidance',

                    'status' => $intervention->status,

                    'notes' => $intervention->notes,

                    'parentContactRequired' => (bool) $intervention->parent_contact_required,

                    'createdAt' => $intervention->created_at?->format(
                        'Y-m-d H:i:s'
                    ),

                    'updatedAt' => $intervention->updated_at?->format(
                        'Y-m-d H:i:s'
                    ),
                ];
            })
            ->values();

        return response()->json([
            'data' => $interventions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        if ($request->has('enrollment_id') && is_string($request->input('enrollment_id'))) {
            $decoded = IdHasher::decode($request->input('enrollment_id'));
            if ($decoded !== null) {
                $request->merge(['enrollment_id' => $decoded]);
            }
        }

        if ($request->has('violation_id') && is_string($request->input('violation_id'))) {
            $decoded = IdHasher::decode($request->input('violation_id'));
            if ($decoded !== null) {
                $request->merge(['violation_id' => $decoded]);
            }
        }

        $validated = $request->validate([
            'enrollment_id' => [
                'required',
                'exists:student_enrollments,id',
            ],

            'violation_id' => [
                'required',
                'exists:violations,id',
            ],

            'intervention_type' => [
                'required',
                'string',
                'max:100',
            ],

            'reason' => [
                'nullable',
                'string',
            ],

            'start_date' => [
                'required',
                'date',
            ],

            'follow_up_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],

            'status' => [
                'nullable',
                Rule::in([
                    'scheduled',
                    'active',
                    'completed',
                ]),
            ],

            'notes' => [
                'nullable',
                'string',
            ],

            'evidence' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,mov,webm',
                'max:2048',
            ],
        ]);

        $violation = Violation::with([
            'reportedBy',
            'violationType',
            'enrollment.student',
        ])
            ->where('id', $validated['violation_id'])
            ->where('enrollment_id', $validated['enrollment_id'])
            ->first();

        if (! $violation) {
            return response()->json([
                'message' => 'The selected violation does not belong to the selected enrollment.',
            ], 422);
        }

        if ($violation->status !== 'under_review') {
            return response()->json([
                'message' => 'An intervention can only be created while the violation is under review.',
            ], 422);
        }

        if (
            Intervention::where(
                'violation_id',
                $validated['violation_id']
            )->exists()
        ) {
            return response()->json([
                'message' => 'An intervention already exists for this violation. Please update the existing intervention instead.',
            ], 409);
        }

        $evidenceFile = $validated['evidence'] ?? null;
        unset($validated['evidence']);
        $validated['recorded_by'] = $user->id;
        $validated['student_id'] = $violation->student_id;
        $evidencePath = null;

        try {
            $intervention = DB::transaction(function () use (
                $validated,
                $evidenceFile,
                $violation,
                $user,
                &$evidencePath
            ): Intervention {
                $intervention = Intervention::create($validated);

                if ($evidenceFile) {
                    $evidencePath = $evidenceFile->store(
                        'violation-evidence',
                        'local'
                    );

                    if (! $evidencePath) {
                        throw ValidationException::withMessages([
                            'evidence' => ['The supporting evidence could not be saved. Please try again.'],
                        ]);
                    }

                    ViolationEvidence::create([
                        'violation_id' => $violation->id,
                        'uploaded_by' => $user->id,
                        'path' => $evidencePath,
                        'original_name' => $evidenceFile->getClientOriginalName(),
                    ]);
                }

                InterventionHistory::create([
                    'intervention_id' => $intervention->id,
                    'modified_by' => $user->id,
                    'old_values' => null,
                    'new_values' => [
                        'intervention_type' => $intervention->intervention_type,
                        'reason' => $intervention->reason,
                        'start_date' => $intervention->start_date?->format('Y-m-d'),
                        'follow_up_date' => $intervention->follow_up_date?->format('Y-m-d'),
                        'status' => $intervention->status,
                        'notes' => $intervention->notes,
                    ],
                ]);

                return $intervention;
            });
        } catch (Throwable $exception) {
            if ($evidencePath) {
                Storage::disk('local')->delete($evidencePath);
            }

            if (
                $exception instanceof QueryException &&
                Intervention::where('violation_id', $validated['violation_id'])
                    ->exists()
            ) {
                return response()->json([
                    'message' => 'An intervention already exists for this violation. Please update the existing intervention instead.',
                ], 409);
            }

            throw $exception;
        }

        $teacher = $violation->reportedBy;
        $student = $violation->enrollment?->student
            ?? $intervention->student()->first();

        $studentName = $student
            ? trim(
                $student->first_name.' '.
                ($student->middle_name
                    ? $student->middle_name.' '
                    : '').
                $student->last_name
            )
            : 'Unknown Student';

        $violationName =
            $violation->violationType?->name
            ?? 'violation';

        if ($teacher) {
            UserNotification::dispatch(
                userId: (int) $teacher->id,
                title: 'Intervention recorded',
                message: "An intervention has been recorded for {$studentName}'s {$violationName} case. The violation remains under review.",
                type: 'intervention',
                violationId: (int) $violation->id,
                status: $violation->status,
            );
        }

        if ($student) {
            foreach ($student->parents as $parent) {
                UserNotification::dispatch(
                    userId: (int) $parent->id,
                    title: 'Intervention recorded',
                    message: "An intervention has been recorded for {$studentName}'s {$violationName} case. Please check the Parent Portal for the latest case information.",
                    type: 'intervention',
                    violationId: (int) $violation->id,
                    status: $violation->status,
                );
            }
        }

        return response()->json([
            'success' => true,

            'message' => 'Intervention recorded successfully.',

            'data' => $intervention->load([
                'student',
                'enrollment.student',
                'violation.violationType',
                'recordedBy',
            ]),
        ], 201);
    }

    public function update(
        Request $request,
        Intervention $intervention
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

        $validated = $request->validate([
            'intervention_type' => [
                'required',
                'string',
                'max:100',
            ],

            'reason' => [
                'nullable',
                'string',
            ],

            'start_date' => [
                'required',
                'date',
            ],

            'follow_up_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],

            'status' => [
                'required',
                Rule::in([
                    'scheduled',
                    'active',
                    'completed',
                ]),
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ]);

        $intervention->load([
            'student',
            'enrollment.student',
            'violation.reportedBy',
            'violation.violationType',
        ]);

        $trackedFields = [
            'intervention_type',
            'reason',
            'start_date',
            'follow_up_date',
            'status',
            'notes',
        ];

        $oldValues = [];
        $newValues = [];

        foreach ($trackedFields as $field) {
            $oldValue = $intervention->{$field};
            $newValue = $validated[$field] ?? null;

            if ($oldValue instanceof Carbon) {
                $oldValue = $oldValue->format('Y-m-d');
            }

            if ($newValue instanceof Carbon) {
                $newValue = $newValue->format('Y-m-d');
            }

            $oldValues[$field] = $oldValue;
            $newValues[$field] = $newValue;
        }

        $hasChanges = false;

        foreach ($trackedFields as $field) {
            $oldValue = $oldValues[$field];
            $newValue = $newValues[$field];

            if ((string) $oldValue !== (string) $newValue) {
                $hasChanges = true;
                break;
            }
        }

        if (! $hasChanges) {
            $intervention->load([
                'student',
                'violation.violationType',
                'recordedBy',
                'histories.modifiedBy',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'No changes were made.',
                'data' => $intervention,
            ]);
        }

        $previousStatus = $intervention->status;
        $newStatus = $validated['status'];

        DB::transaction(function () use (
            $intervention,
            $validated,
            $oldValues,
            $newValues,
            $user,
            $newStatus
        ) {
            $intervention->update($validated);

            InterventionHistory::create([
                'intervention_id' => $intervention->id,
                'modified_by' => $user->id,
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ]);

            /*
             * Completing the intervention closes the entire case.
             */
            if ($newStatus === 'completed') {
                $violation = $intervention->violation;

                if (
                    $violation &&
                    $violation->status !== 'closed'
                ) {
                    $violation->update([
                        'status' => 'closed',
                    ]);
                }
            }
        });

        $intervention->refresh();

        $intervention->load([
            'student',
            'violation.reportedBy',
            'violation.violationType',
            'recordedBy',
            'histories.modifiedBy',
        ]);

        $violation = $intervention->violation;
        $teacher = $violation?->reportedBy;

        $student = $intervention->enrollment?->student
            ?? $intervention->student;

        $studentName = $student
            ? trim(
                $student->first_name.' '.
                ($student->middle_name
                    ? $student->middle_name.' '
                    : '').
                $student->last_name
            )
            : 'Unknown Student';

        $violationName =
            $violation?->violationType?->name
            ?? 'violation';

        /*
         * Notify the reporting teacher when the intervention is updated.
         *
         * The Guidance user who made the change is never notified.
         * Email is sent only when the intervention is completed and
         * the entire case is closed.
         */
        if ($teacher) {
            $notificationTitle =
                $newStatus === 'completed'
                    ? 'Case closed'
                    : 'Intervention updated';

            $notificationMessage =
                $newStatus === 'completed'
                    ? "The {$violationName} case for {$studentName} has been completed and closed."
                    : "The intervention for {$studentName}'s {$violationName} case has been updated.";

            UserNotification::dispatch(
                userId: (int) $teacher->id,
                title: $notificationTitle,
                message: $notificationMessage,
                type: 'intervention',
                violationId: (int) $violation->id,
                status: $violation->status,
            );

            if ($newStatus === 'completed') {
                $this->sendCaseUpdateEmail(
                    $teacher->email,
                    $teacher->name,
                    $studentName,
                    $violationName,
                    $intervention->intervention_type,
                    $newStatus,
                    'closed'
                );
            }
        }

        /*
         * Parent website notification is sent for every intervention update.
         * Email is sent only when the intervention is completed and the
         * entire case is closed.
         */
        if ($student) {
            foreach ($student->parents as $parent) {
                if ($newStatus === 'completed') {
                    UserNotification::dispatch(
                        userId: (int) $parent->id,
                        title: 'Case closed',
                        message: "The {$violationName} case for {$studentName} has been completed and closed.",
                        type: 'violation',
                        violationId: (int) $violation->id,
                        status: 'closed',
                    );

                    if (! empty($parent->email)) {
                        $this->sendCaseUpdateEmail(
                            $parent->email,
                            $parent->name,
                            $studentName,
                            $violationName,
                            $intervention->intervention_type,
                            $newStatus,
                            'closed'
                        );
                    }
                } else {
                    UserNotification::dispatch(
                        userId: (int) $parent->id,
                        title: 'Intervention updated',
                        message: "The intervention for {$studentName}'s {$violationName} case has been updated. Please check the Parent Portal for the latest case information.",
                        type: 'intervention',
                        violationId: (int) $violation->id,
                        status: $violation->status,
                    );
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => $newStatus === 'completed'
                    ? 'Intervention completed and case closed successfully.'
                    : 'Intervention updated successfully.',
            'data' => $intervention,
        ]);
    }

    public function history(
        Request $request,
        Intervention $intervention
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

        $histories = $intervention
            ->histories()
            ->with('modifiedBy')
            ->latest()
            ->get()
            ->map(function ($history) {
                return [
                    'id' => IdHasher::encode($history->id),

                    'oldValues' => $history->old_values,

                    'newValues' => $history->new_values,

                    'modifiedBy' => $history->modifiedBy?->name
                        ?? 'Unknown',

                    'modifiedAt' => $history->created_at?->format(
                        'Y-m-d H:i:s'
                    ),
                ];
            })
            ->values();

        return response()->json([
            'data' => $histories,
        ]);
    }

    public function notifyParent(
        Request $request,
        Intervention $intervention
    ): JsonResponse {
        $user = $request->user();

        if (! $user || ! $user->isGuidance()) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $intervention->load([
            'enrollment.student.parents',
            'violation.violationType',
        ]);

        $student = $intervention->enrollment?->student
            ?? $intervention->student;
        $parents = $student?->parents;

        if (! $parents || $parents->isEmpty()) {
            return response()->json([
                'message' => 'No parent account is linked to this student.',
            ], 422);
        }

        $studentName = trim(
            $student->first_name.' '.
            ($student->middle_name
                ? $student->middle_name.' '
                : '').
            $student->last_name
        );

        $studentId = $student->student_id ?? 'N/A';
        $gradeLevel = $student->grade_level ?? 'N/A';
        $section = $student->section ?? 'N/A';

        $violationName =
            $intervention->violation?->violationType?->name
            ?? 'violation';

        $title = 'Guidance Update';

        $message =
            'Your presence is needed at the Guidance Office regarding '
            ."{$studentName}'s {$violationName} case. "
            .'Please visit the Guidance Office to discuss this matter.';

        $emailSent = 0;
        $emailFailed = 0;
        $smsSent = 0;
        $smsFailed = 0;

        foreach ($parents as $parent) {
            /*
             * Website notification
             */
            UserNotification::dispatch(
                userId: (int) $parent->id,
                title: $title,
                message: $message,
                type: 'intervention',
                violationId: (int) $intervention->violation_id,
                status: $intervention->violation?->status,
            );

            /*
             * Email notification
             */
            if (! empty($parent->email)) {
                try {
                    $emailSubject =
                        'VIOLA - Guidance Update';

                    Mail::send(
                        'emails.intervention-updated',
                        [
                            'recipientName' => $parent->name,
                            'studentName' => $studentName,
                            'violationName' => $violationName,
                            'interventionType' => $intervention->intervention_type,
                            'interventionStatusLabel' => ucfirst(
                                str_replace('_', ' ', $intervention->status)
                            ),
                            'caseStatusLabel' => ucfirst(
                                str_replace(
                                    '_',
                                    ' ',
                                    $intervention->violation?->status ?? 'under_review'
                                )
                            ),
                            'emailTitle' => 'Guidance Update',
                            'bodyMessage' => 'The Guidance Office has an important update regarding your child. Please review the latest case information through the VIOLA Parent Portal.',
                        ],
                        function ($mail) use (
                            $parent,
                            $emailSubject
                        ) {
                            $mail
                                ->to($parent->email)
                                ->subject($emailSubject);
                        }
                    );

                    $emailSent++;
                } catch (Throwable $e) {
                    $emailFailed++;

                    Log::error(
                        'VIOLA Notify Parent email failed.',
                        [
                            'parent_id' => $parent->id,
                            'intervention_id' => $intervention->id,
                            'exception_class' => $e::class,
                        ]
                    );
                }
            } else {
                $emailFailed++;

                Log::warning(
                    'VIOLA Notify Parent skipped because parent has no email.',
                    [
                        'parent_id' => $parent->id,
                        'intervention_id' => $intervention->id,
                    ]
                );
            }

            /*
             * SMS notification
             *
             * SemaphoreService already normalizes Philippine numbers.
             * If VIOLA is not yet an approved Semaphore Sender Name,
             * this will fail gracefully and be logged.
             */
            if (! empty($parent->phone)) {
                try {
                    $smsMessage =
                        'VIOLA Guidance Notice: '
                        .'Your presence is needed at the Guidance Office regarding your child, '
                        ."{$studentName}'s {$violationName} case. "
                        .'Please visit the Guidance Office to discuss this matter.';

                    app(SemaphoreService::class)->send(
                        (string) $parent->phone,
                        $smsMessage
                    );

                    $smsSent++;
                } catch (Throwable $e) {
                    $smsFailed++;

                    Log::error(
                        'VIOLA Notify Parent SMS failed.',
                        [
                            'parent_id' => $parent->id,
                            'intervention_id' => $intervention->id,
                            'exception_class' => $e::class,
                        ]
                    );
                }
            } else {
                $smsFailed++;

                Log::warning(
                    'VIOLA Notify Parent skipped because parent has no phone number.',
                    [
                        'parent_id' => $parent->id,
                        'intervention_id' => $intervention->id,
                    ]
                );
            }
        }

        $messageText =
            'Parent notification sent successfully.';

        if ($smsFailed > 0) {
            $messageText .=
                ' Some SMS messages could not be sent yet.';
        }

        return response()->json([
            'success' => true,

            'message' => $messageText,

            'parent_count' => $parents->count(),

            'email_sent' => $emailSent,

            'email_failed' => $emailFailed,

            'sms_sent' => $smsSent,

            'sms_failed' => $smsFailed,
        ]);
    }

    private function sendCaseUpdateEmail(
        ?string $email,
        ?string $recipientName,
        string $studentName,
        string $violationName,
        string $interventionType,
        string $interventionStatus,
        string $caseStatus
    ): void {
        if (empty($email)) {
            return;
        }

        try {
            $caseStatusText = ucfirst(
                str_replace('_', ' ', $caseStatus)
            );

            $interventionStatusText = ucfirst(
                str_replace('_', ' ', $interventionStatus)
            );

            $emailTitle =
                $interventionStatus === 'completed'
                    ? 'Case Closed'
                    : 'Intervention Updated';

            $bodyMessage =
                $interventionStatus === 'completed'
                    ? "The intervention for {$studentName}'s {$violationName} case has been completed and the case is now closed."
                    : "The intervention for {$studentName}'s {$violationName} case has been updated by the Guidance Office.";

            $emailSubject =
                "VIOLA - {$studentName} Case {$caseStatusText}";

            Mail::send(
                'emails.intervention-updated',
                [
                    'recipientName' => $recipientName,
                    'studentName' => $studentName,
                    'violationName' => $violationName,
                    'interventionType' => $interventionType,
                    'interventionStatusLabel' => $interventionStatusText,
                    'caseStatusLabel' => $caseStatusText,
                    'emailTitle' => $emailTitle,
                    'bodyMessage' => $bodyMessage,
                ],
                function ($mail) use (
                    $email,
                    $emailSubject
                ) {
                    $mail
                        ->to($email)
                        ->subject($emailSubject);
                }
            );
        } catch (Throwable $e) {
            Log::error(
                'VIOLA case update email failed.',
                [
                    'exception_class' => $e::class,
                ]
            );
        }
    }
}
