<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SecureMediaController extends Controller
{
    /**
     * Stream a protected media file using a cryptographically signed URL.
     * Prevents filepath crawling and directory traversal by verifying HMAC signatures,
     * resolving obfuscated resource IDs, and streaming directly from private storage.
     */
    public function stream(Request $request, string $user, string $token): BinaryFileResponse
    {
        // 1. Verify cryptographic URL signature and expiration (24h)
        if (! $request->hasValidSignature()) {
            abort(403, 'Invalid or expired media signature.');
        }

        // 2. Resolve user ID from hashed parameter
        $userId = IdHasher::decode($user);
        if ($userId === null && (app()->environment('testing') || app()->environment('local')) && is_numeric($user)) {
            $userId = (int) $user;
        }

        if (! $userId) {
            abort(404, 'User resource not found.');
        }

        $userModel = User::find($userId);
        if (! $userModel || ! $userModel->profile_photo) {
            abort(404, 'File not found.');
        }

        // 3. Verify opaque token matches HMAC of the physical filepath
        $expectedToken = substr(hash_hmac('sha256', $userModel->profile_photo, config('app.key')), 0, 16);
        if (! hash_equals($expectedToken, $token)) {
            abort(403, 'Invalid file token.');
        }

        $relativePath = $userModel->profile_photo;

        $disk = Storage::disk('local')->exists($relativePath) ? 'local' : 'public';
        $fullPath = Storage::disk($disk)->path($relativePath);

        // 5. Enforce path traversal prevention
        $realPath = realpath($fullPath);
        if (! $realPath || ! file_exists($realPath) || ! is_file($realPath)) {
            abort(404, 'Invalid file path.');
        }

        // Ensure file is within disk directory
        $allowedBase = realpath(Storage::disk($disk)->path(''));
        if ($allowedBase) {
            $normalizedReal = str_replace('\\', '/', strtolower($realPath));
            $normalizedBase = str_replace('\\', '/', strtolower($allowedBase));
            if (! str_starts_with($normalizedReal, $normalizedBase)) {
                abort(403, 'Access denied.');
            }
        }

        $mimeType = mime_content_type($realPath) ?: 'application/octet-stream';

        $response = response()->file($realPath, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(86400);

        return $response;
    }
}
