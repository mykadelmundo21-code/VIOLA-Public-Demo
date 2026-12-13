<?php

namespace App\Http\Controllers;

use App\Imports\StudentImport;
use App\Models\ParentInformation;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\IdHasher;
use App\Services\Sf1StudentImportParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

class TeacherStudentController extends Controller
{
    // Teacher

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher->role !== 'teacher') {
            return response()->json([
                'message' => 'Only teacher accounts can access this resource.',
            ], 403);
        }

        $currentSchoolYear = StudentEnrollment::currentSchoolYear();

        $enrollments = StudentEnrollment::with([
            'student.parentInformation',
            'student.parents',
        ])
            ->where('teacher_id', $teacher->id)
            ->where('school_year', $currentSchoolYear)
            ->get()
            ->sortBy([
                ['student.last_name', 'asc'],
                ['student.first_name', 'asc'],
            ]);

        return response()->json([
            'students' => $enrollments->map(function (
                StudentEnrollment $enrollment
            ) {
                $student = $enrollment->student;
                $parentInformation = $student->parentInformation;
                $parentAccount = $student->parents->first();

                return $this->formatStudent(
                    $student,
                    $parentInformation,
                    $parentAccount,
                    $enrollment
                );
            })->values(),
            'current_school_year' => $currentSchoolYear,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher->role !== 'teacher') {
            return response()->json([
                'message' => 'Only teacher accounts can add students.',
            ], 403);
        }

        $validated = $request->validate([
            'student_id' => [
                'required',
                'string',
                'max:50',
            ],
            'first_name' => [
                'required',
                'string',
                'max:100',
            ],
            'middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'last_name' => [
                'required',
                'string',
                'max:100',
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'contact' => [
                'nullable',
                'string',
                'max:20',
            ],
            'parent_name' => [
                'required',
                'string',
                'max:255',
            ],
            'parent_email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'parent_contact' => [
                'nullable',
                'string',
                'max:20',
            ],
            'grade_level' => [
                'required',
                'in:Grade 11,Grade 12',
            ],
            'section' => [
                'required',
                'string',
                'max:100',
            ],
            'school_year' => [
                'required',
                'string',
                'max:20',
            ],
        ]);

        try {
            $result = DB::transaction(function () use (
                $validated,
                $teacher
            ) {
                $studentId = trim($validated['student_id']);
                $schoolYear = trim($validated['school_year']);
                $student = Student::query()
                    ->where('student_id', $studentId)
                    ->lockForUpdate()
                    ->first();

                if ($student && $student->enrollments()
                    ->where('school_year', $schoolYear)
                    ->exists()) {
                    throw new \RuntimeException(
                        'This student is already enrolled for the selected school year.',
                        409
                    );
                }

                if (! $student) {
                    $student = Student::create([
                        'student_id' => $studentId,
                        'first_name' => trim($validated['first_name']),
                        'middle_name' => ! empty($validated['middle_name'])
                            ? trim($validated['middle_name'])
                            : null,
                        'last_name' => trim($validated['last_name']),
                        'email' => ! empty($validated['email'])
                            ? trim($validated['email'])
                            : null,
                        'contact' => ! empty($validated['contact'])
                            ? trim($validated['contact'])
                            : null,
                        'grade_level' => $validated['grade_level'],
                        'section' => trim($validated['section']),
                        'school_year' => $schoolYear,
                        'status' => 'active',
                        'teacher_id' => $teacher->id,
                    ]);
                }

                $enrollment = StudentEnrollment::create([
                    'student_id' => $student->id,
                    'school_year' => $schoolYear,
                    'grade_level' => $validated['grade_level'],
                    'section' => trim($validated['section']),
                    'teacher_id' => $teacher->id,
                    'status' => 'active',
                ]);

                $student->update([
                    'grade_level' => $enrollment->grade_level,
                    'section' => $enrollment->section,
                    'school_year' => $enrollment->school_year,
                    'status' => $enrollment->status,
                    'teacher_id' => $enrollment->teacher_id,
                ]);

                ParentInformation::updateOrCreate([
                    'student_id' => $student->id,
                ], [
                    'parent_name' => trim($validated['parent_name']),
                    'parent_email' => ! empty($validated['parent_email'])
                        ? trim($validated['parent_email'])
                        : null,
                    'parent_contact' => ! empty($validated['parent_contact'])
                        ? trim($validated['parent_contact'])
                        : null,
                ]);

                return [$student, $enrollment];
            });

            [$student, $enrollment] = $result;
            $student = $student
                ->fresh()
                ->load([
                    'parentInformation',
                    'parents',
                ]);

            $parentInformation = $student->parentInformation;
            $parentAccount = $student->parents->first();

            return response()->json([
                'message' => 'Student added successfully.',
                'student' => $this->formatStudent(
                    $student,
                    $parentInformation,
                    $parentAccount,
                    $enrollment
                ),
            ], 201);
        } catch (\Throwable $e) {
            if ($e->getCode() === 409) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 409);
            }

            Log::error('Unable to add student enrollment.', [
                'user_id' => $teacher->id,
                'exception_class' => $e::class,
            ]);

            return response()->json([
                'message' => 'Unable to add student.',
            ], 500);
        }
    }

    public function update(
        Request $request,
        StudentEnrollment $enrollment
    ): JsonResponse {
        $teacher = $request->user();

        if ($teacher->role !== 'teacher') {
            return response()->json([
                'message' => 'Only teacher accounts can edit students.',
            ], 403);
        }

        if ($enrollment->teacher_id !== $teacher->id) {
            return response()->json([
                'message' => 'You can only edit students assigned to you.',
            ], 403);
        }

        $student = $enrollment->student;

        $validated = $request->validate([
            'student_id' => [
                'required',
                'string',
                'max:50',
                'unique:students,student_id,'.$student->id,
            ],
            'first_name' => [
                'required',
                'string',
                'max:100',
            ],
            'middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'last_name' => [
                'required',
                'string',
                'max:100',
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'contact' => [
                'nullable',
                'string',
                'max:20',
            ],
            'parent_name' => [
                'required',
                'string',
                'max:255',
            ],
            'parent_email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'parent_contact' => [
                'nullable',
                'string',
                'max:20',
            ],
            'grade_level' => [
                'required',
                'in:Grade 11,Grade 12',
            ],
            'section' => [
                'required',
                'string',
                'max:100',
            ],
            'school_year' => [
                'required',
                'string',
                'max:20',
            ],
            'status' => [
                'required',
                'in:active,inactive',
            ],
        ]);

        try {
            $updatedEnrollment = DB::transaction(function () use (
                $validated,
                $student,
                $enrollment
            ) {
                $schoolYear = trim($validated['school_year']);

                if ($enrollment->student_id !== $student->id) {
                    throw new \RuntimeException(
                        'The enrollment does not belong to this student.',
                        422
                    );
                }

                if ($student->enrollments()
                    ->where('school_year', $schoolYear)
                    ->where('id', '!=', $enrollment->id)
                    ->exists()) {
                    throw new \RuntimeException(
                        'This student is already enrolled for the selected school year.',
                        409
                    );
                }

                $student->update([
                    'student_id' => trim($validated['student_id']),
                    'first_name' => trim($validated['first_name']),
                    'middle_name' => ! empty($validated['middle_name'])
                        ? trim($validated['middle_name'])
                        : null,
                    'last_name' => trim($validated['last_name']),
                    'email' => ! empty($validated['email'])
                        ? trim($validated['email'])
                        : null,
                    'contact' => ! empty($validated['contact'])
                        ? trim($validated['contact'])
                        : null,
                    'grade_level' => $validated['grade_level'],
                    'section' => trim($validated['section']),
                    'school_year' => $schoolYear,
                    'status' => $validated['status'],
                ]);

                $enrollment->update([
                    'school_year' => $schoolYear,
                    'grade_level' => $validated['grade_level'],
                    'section' => trim($validated['section']),
                    'status' => $validated['status'],
                ]);

                ParentInformation::updateOrCreate(
                    ['student_id' => $student->id],
                    [
                        'parent_name' => trim($validated['parent_name']),
                        'parent_email' => ! empty($validated['parent_email'])
                            ? trim($validated['parent_email'])
                            : null,
                        'parent_contact' => ! empty($validated['parent_contact'])
                            ? trim($validated['parent_contact'])
                            : null,
                    ]
                );

                return $enrollment->fresh();
            });

            $student = $student
                ->fresh()
                ->load([
                    'parentInformation',
                    'parents',
                ]);

            $parentInformation = $student->parentInformation;
            $parentAccount = $student->parents->first();

            return response()->json([
                'message' => 'Student information updated successfully.',
                'student' => $this->formatStudent(
                    $student,
                    $parentInformation,
                    $parentAccount,
                    $updatedEnrollment
                ),
            ]);
        } catch (\Throwable $e) {
            if ($e->getCode() === 409) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 409);
            }

            if ($e instanceof \RuntimeException && $e->getCode() === 422) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }

            Log::error('Unable to update student enrollment.', [
                'user_id' => $teacher->id,
                'enrollment_id' => $enrollment->id,
                'exception_class' => $e::class,
            ]);

            return response()->json([
                'message' => 'Unable to update student.',
            ], 500);
        }
    }

    public function bulkStore(Request $request): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher->role !== 'teacher') {
            return response()->json([
                'message' => 'Only teacher accounts can upload students.',
            ], 403);
        }

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:csv,txt,xlsx,xls',
                'max:10240',
            ],
        ]);

        try {
            $uploadedFile = $request->file('file');
            $sf1 = in_array(
                strtolower($uploadedFile->getClientOriginalExtension()),
                ['xls', 'xlsx'],
                true
            )
                ? app(Sf1StudentImportParser::class)->parse(
                    $uploadedFile->getRealPath()
                )
                : null;

            if ($sf1 !== null) {
                $rows = $sf1['rows'];
            } else {
                $sheets = Excel::toArray(new StudentImport, $uploadedFile);
                $rows = $sheets[0] ?? [];
            }

            if (empty($rows)) {
                return response()->json([
                    'message' => 'The uploaded file contains no student records.',
                ], 422);
            }

            $created = [];
            $reused = [];
            $newIdentities = [];
            $duplicates = [];
            $invalid = [];

            DB::transaction(function () use (
                $rows,
                $teacher,
                $sf1,
                &$created,
                &$reused,
                &$newIdentities,
                &$duplicates,
                &$invalid
            ) {
                $fileEnrollments = [];

                foreach ($rows as $index => $row) {
                    $rowNumber = $row['_row_number'] ?? ($index + 2);

                    $studentId = trim(
                        (string) ($row['student_id'] ?? '')
                    );

                    $firstName = trim(
                        (string) ($row['first_name'] ?? '')
                    );

                    $middleName = trim(
                        (string) ($row['middle_name'] ?? '')
                    );

                    $lastName = trim(
                        (string) ($row['last_name'] ?? '')
                    );

                    $studentEmail = trim(
                        (string) ($row['student_email'] ?? '')
                    );

                    $studentContact = trim(
                        (string) ($row['student_contact'] ?? '')
                    );

                    $parentName = trim(
                        (string) ($row['parent_name'] ?? '')
                    );

                    $parentEmail = trim(
                        (string) ($row['parent_email'] ?? '')
                    );

                    $parentContact = trim(
                        (string) ($row['parent_contact'] ?? '')
                    );

                    $gradeLevel = trim(
                        (string) ($row['grade_level'] ?? '')
                    );

                    $section = trim(
                        (string) ($row['section'] ?? '')
                    );

                    $schoolYear = trim(
                        (string) ($row['school_year'] ?? '')
                    );

                    if (
                        $studentId === '' &&
                        $firstName === '' &&
                        $lastName === '' &&
                        $parentName === '' &&
                        $gradeLevel === '' &&
                        $section === '' &&
                        $schoolYear === ''
                    ) {
                        continue;
                    }

                    if ($gradeLevel === '11') {
                        $gradeLevel = 'Grade 11';
                    }

                    if ($gradeLevel === '12') {
                        $gradeLevel = 'Grade 12';
                    }

                    $validator = Validator::make(
                        [
                            'student_id' => $studentId,
                            'first_name' => $firstName,
                            'middle_name' => $middleName ?: null,
                            'last_name' => $lastName,
                            'email' => $studentEmail ?: null,
                            'contact' => $studentContact ?: null,
                            'parent_name' => $parentName,
                            'parent_email' => $parentEmail ?: null,
                            'parent_contact' => $parentContact ?: null,
                            'grade_level' => $gradeLevel,
                            'section' => $section,
                            'school_year' => $schoolYear,
                        ],
                        [
                            'student_id' => [
                                'required',
                                'string',
                                'max:50',
                            ],
                            'first_name' => [
                                'required',
                                'string',
                                'max:100',
                            ],
                            'middle_name' => [
                                'nullable',
                                'string',
                                'max:100',
                            ],
                            'last_name' => [
                                'required',
                                'string',
                                'max:100',
                            ],
                            'email' => [
                                'nullable',
                                'email',
                                'max:255',
                            ],
                            'contact' => [
                                'nullable',
                                'string',
                                'max:20',
                            ],
                            'parent_name' => [
                                'required',
                                'string',
                                'max:255',
                            ],
                            'parent_email' => [
                                'nullable',
                                'email',
                                'max:255',
                            ],
                            'parent_contact' => [
                                'nullable',
                                'string',
                                'max:20',
                            ],
                            'grade_level' => [
                                'required',
                                'in:Grade 11,Grade 12',
                            ],
                            'section' => [
                                'required',
                                'string',
                                'max:100',
                            ],
                            'school_year' => [
                                'required',
                                'string',
                                'max:20',
                            ],
                        ]
                    );

                    if ($validator->fails()) {
                        $invalid[] = [
                            'row' => $rowNumber,
                            'student_id' => $studentId,
                            'errors' => $validator->errors()->all(),
                        ];

                        continue;
                    }

                    $normalizedId = strtolower($studentId);
                    $enrollmentKey = $normalizedId.'|'.$schoolYear;

                    if (isset($fileEnrollments[$enrollmentKey])) {
                        $duplicates[] = [
                            'row' => $rowNumber,
                            'student_id' => $studentId,
                            'school_year' => $schoolYear,
                            'reason' => 'Duplicate enrollment in uploaded file.',
                        ];

                        continue;
                    }

                    $student = Student::query()
                        ->whereRaw('LOWER(student_id) = ?', [$normalizedId])
                        ->lockForUpdate()
                        ->first();

                    if ($student && $student->enrollments()
                        ->where('school_year', $schoolYear)
                        ->exists()) {
                        $duplicates[] = [
                            'row' => $rowNumber,
                            'student_id' => $studentId,
                            'school_year' => $schoolYear,
                            'reason' => 'Student is already enrolled for this school year.',
                        ];

                        $fileEnrollments[$enrollmentKey] = true;

                        continue;
                    }

                    if (! $student) {
                        $student = Student::create([
                            'student_id' => $studentId,
                            'first_name' => $firstName,
                            'middle_name' => $middleName ?: null,
                            'last_name' => $lastName,
                            'email' => $studentEmail ?: null,
                            'contact' => $studentContact ?: null,
                            'grade_level' => $gradeLevel,
                            'section' => $section,
                            'school_year' => $schoolYear,
                            'status' => 'active',
                            'teacher_id' => $teacher->id,
                        ]);

                        $newIdentities[] = $student->id;
                    } else {
                        $reused[] = $student->id;
                    }

                    $enrollment = StudentEnrollment::create([
                        'student_id' => $student->id,
                        'school_year' => $schoolYear,
                        'grade_level' => $gradeLevel,
                        'section' => $section,
                        'teacher_id' => $teacher->id,
                        'status' => 'active',
                    ]);

                    $student->update([
                        'grade_level' => $enrollment->grade_level,
                        'section' => $enrollment->section,
                        'school_year' => $enrollment->school_year,
                        'status' => $enrollment->status,
                        'teacher_id' => $enrollment->teacher_id,
                    ]);

                    $parentInformation = ParentInformation::firstOrNew([
                        'student_id' => $student->id,
                    ]);
                    $parentInformation->parent_name = $parentName;
                    $parentInformation->parent_email = $parentEmail
                        ?: $parentInformation->parent_email;
                    $parentInformation->parent_contact = $parentContact
                        ?: $parentInformation->parent_contact;
                    $parentInformation->save();

                    if (
                        $sf1 !== null &&
                        preg_match('/^[0-9]{11}$/', $parentContact) === 1
                    ) {
                        foreach ($student->parents as $parentAccount) {
                            if (! $parentAccount->phone) {
                                $parentAccount->update([
                                    'phone' => $parentContact,
                                ]);
                            }
                        }
                    }

                    $created[] = $enrollment->id;
                    $fileEnrollments[$enrollmentKey] = true;
                }
            });

            return response()->json([
                'message' => 'Student upload completed.',
                'created_count' => count($created),
                'reused_count' => count($reused),
                'new_identity_count' => count($newIdentities),
                'duplicate_count' => count($duplicates),
                'invalid_count' => count($invalid),
                'duplicates' => $duplicates,
                'invalid_rows' => $invalid,
            ]);
        } catch (\Throwable $e) {
            Log::error('Unable to process student import.', [
                'user_id' => $teacher->id,
                'exception_class' => $e::class,
            ]);

            return response()->json([
                'message' => 'Unable to process the uploaded file.',
            ], 500);
        }
    }

    private function formatStudent(
        Student $student,
        ?ParentInformation $parent,
        ?User $parentAccount = null,
        ?StudentEnrollment $enrollment = null
    ): array {
        $resolvedParent = null;

        $enrollment ??= $student->currentEnrollment;
        if ($parent) {
            $resolvedParent = [
                'id' => IdHasher::encode($parentAccount?->id ?? $parent->id),
                'name' => $parent->parent_name,
                'email' => $parent->parent_email,
                'contact' => $parent->parent_contact,
            ];
        } elseif ($parentAccount) {
            $resolvedParent = [
                'id' => IdHasher::encode($parentAccount->id),
                'name' => $parentAccount->name,
                'email' => $parentAccount->email,
                'contact' => $parentAccount->phone,
            ];
        }

        return [
            'id' => $enrollment ? IdHasher::encode($enrollment->id) : IdHasher::encode($student->id),
            'enrollment_id' => $enrollment ? IdHasher::encode($enrollment->id) : null,
            'student_id' => $student->student_id,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'name' => trim(
                $student->first_name.' '.
                ($student->middle_name
                    ? $student->middle_name.' '
                    : '').
                $student->last_name
            ),
            'email' => $student->email,
            'contact' => $student->contact,
            'grade_level' => $enrollment?->grade_level
                ?? $student->grade_level,
            'section' => $enrollment?->section
                ?? $student->section,
            'school_year' => $enrollment?->school_year
                ?? $student->school_year,
            'status' => $enrollment?->status
                ?? $student->status,
            'parent' => $resolvedParent,
        ];
    }
}
