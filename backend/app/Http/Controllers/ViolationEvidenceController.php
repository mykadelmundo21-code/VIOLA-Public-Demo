<?php

namespace App\Http\Controllers;

use App\Models\Violation;
use App\Models\ViolationEvidence;
use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ViolationEvidenceController extends Controller
{
    public function show(Request $request, string $violationId): BinaryFileResponse
    {
        $user = $this->requireViewer($request);
        $violation = $this->visibleViolations($user)
            ->whereKey($this->decodeId($violationId))
            ->firstOrFail();

        return $this->streamEvidence($violation->evidence_path);
    }

    public function index(Request $request, string $violationId): JsonResponse
    {
        $user = $this->requireViewer($request);
        $violation = $this->visibleViolations($user)
            ->with(['reportedBy', 'evidenceFiles.uploadedBy'])
            ->whereKey($this->decodeId($violationId))
            ->firstOrFail();

        $evidence = [];
        if ($violation->evidence_path) {
            $evidence[] = [
                'id' => null,
                'source' => 'report',
                'originalName' => null,
                'uploadedBy' => $violation->reporter_display_name,
                'uploadedAt' => $violation->created_at?->toIso8601String(),
            ];
        }

        foreach ($violation->evidenceFiles as $file) {
            $evidence[] = [
                'id' => IdHasher::encode($file->id),
                'source' => 'investigation',
                'originalName' => $file->original_name,
                'uploadedBy' => $file->uploadedBy?->name ?? 'Unknown',
                'uploadedAt' => $file->created_at?->toIso8601String(),
            ];
        }

        return response()->json([
            'data' => $evidence,
        ]);
    }

    public function store(Request $request, string $violationId): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->isGuidance()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'evidence' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,mov,webm',
                'max:2048',
            ],
        ]);

        $violation = Violation::query()
            ->whereKey($this->decodeId($violationId))
            ->firstOrFail();

        if ($violation->status === 'closed' || ! $violation->interventions()->exists()) {
            return response()->json([
                'message' => 'Investigation evidence can only be added to an active case with an intervention.',
            ], 422);
        }

        $file = $validated['evidence'];
        $path = $file->store('violation-evidence', 'local');
        if (! $path) {
            throw ValidationException::withMessages([
                'evidence' => ['The investigation evidence could not be saved. Please try again.'],
            ]);
        }

        try {
            $evidence = DB::transaction(fn (): ViolationEvidence => ViolationEvidence::create([
                'violation_id' => $violation->id,
                'uploaded_by' => $user->id,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
            ]));
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json([
            'message' => 'Investigation evidence added successfully.',
            'data' => [
                'id' => IdHasher::encode($evidence->id),
                'source' => 'investigation',
                'originalName' => $evidence->original_name,
                'uploadedBy' => $user->name,
                'uploadedAt' => $evidence->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function showInvestigation(
        Request $request,
        string $violationId,
        string $evidenceId
    ): BinaryFileResponse {
        $user = $this->requireViewer($request);
        $violation = $this->visibleViolations($user)
            ->whereKey($this->decodeId($violationId))
            ->firstOrFail();
        $evidence = $violation->evidenceFiles()
            ->whereKey($this->decodeId($evidenceId))
            ->firstOrFail();

        return $this->streamEvidence($evidence->path);
    }

    private function requireViewer(Request $request): User
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        if (! in_array($user->role, ['teacher', 'guidance', 'guidance_assistant'], true)) {
            abort(403);
        }

        return $user;
    }

    private function visibleViolations(User $user): Builder
    {
        $query = Violation::query();

        if ($user->role === 'teacher') {
            $query->where(function (Builder $visibleViolations) use ($user): void {
                $visibleViolations
                    ->where('reported_by', $user->id)
                    ->orWhere(function (Builder $sharedReports) use ($user): void {
                        $sharedReports
                            ->where('notify_adviser', true)
                            ->whereHas('reportedBy', function (Builder $reporter): void {
                                $reporter->whereIn('role', ['guidance', 'guidance_assistant']);
                            })
                            ->whereHas('enrollment', function (Builder $enrollment) use ($user): void {
                                $enrollment->where('teacher_id', $user->id);
                            });
                    });
            });
        }

        return $query;
    }

    private function decodeId(string $id): ?int
    {
        $decodedId = IdHasher::decode($id);
        if (
            $decodedId === null
            && (app()->environment('testing') || app()->environment('local'))
            && ctype_digit($id)
        ) {
            return (int) $id;
        }

        return $decodedId;
    }

    private function streamEvidence(?string $path): BinaryFileResponse
    {
        if (! $path || ! preg_match('#^violation-evidence/[A-Za-z0-9._-]+$#', $path)) {
            abort(404);
        }

        $disk = Storage::disk('local');
        $realPath = realpath($disk->path($path));
        $allowedBase = realpath($disk->path(''));

        if (! $realPath || ! is_file($realPath) || ! $allowedBase) {
            abort(404);
        }

        $normalizedPath = str_replace('\\', '/', strtolower($realPath));
        $normalizedBase = rtrim(str_replace('\\', '/', strtolower($allowedBase)), '/').'/';

        if (! str_starts_with($normalizedPath, $normalizedBase)) {
            abort(403);
        }

        $mimeType = mime_content_type($realPath) ?: 'application/octet-stream';

        return response()->file($realPath, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
