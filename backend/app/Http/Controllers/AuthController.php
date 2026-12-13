<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use App\Services\IdHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    private const PASSWORD_COMPLEXITY_RULE =
        'regex:/^(?=.*\p{L})(?=.*\p{N})(?=.*[^\p{L}\p{N}\s]).{8,}$/u';

    private function userData(User $user): array
    {
        return [
            'id' => IdHasher::encode($user->id),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'permissions' => User::ROLE_PERMISSIONS[$user->role] ?? [],
            'phone' => $user->phone,

            'profile_photo' => $user->getProfilePhotoUrl(),

            'dark_mode' => (bool) $user->dark_mode,
            'notifications_enabled' => (bool) $user->notifications_enabled,
            'case_updates' => (bool) $user->case_updates,
            'system_notifications' => (bool) $user->system_notifications,
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => [
                'required',
                'email',
            ],
            'password' => [
                'required',
                'string',
            ],
            'remember' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::where(
            'email',
            $email
        )->first();

        if (
            ! $user ||
            ! $user->is_active ||
            ! Hash::check(
                $validated['password'],
                $user->password
            )
        ) {
            return response()->json([
                'message' => 'The email or password you entered is incorrect.',
            ], 401);
        }

        $remember = (bool) ($validated['remember'] ?? false);
        $expiresAt = $remember
            ? now()->addDays(config('sanctum.remember_token_lifetime_days'))
            : now()->addHours(config('sanctum.token_lifetime_hours'));

        $accessToken = $user->createToken(
            $remember ? 'viola-web-remembered' : 'viola-web',
            ['*'],
            $expiresAt
        );

        return response()->json([
            'message' => 'Login successful.',
            'token' => $accessToken->plainTextToken,
            'token_expires_at' => $accessToken->accessToken->expires_at?->toISOString(),
            'user' => $this->userData($user),
        ]);
    }

    public function logout(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        if ($user) {
            $user
                ->currentAccessToken()
                ?->delete();
        }

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        return response()->json([
            'user' => $this->userData($user),
        ]);
    }

    public function changePassword(
        Request $request
    ): JsonResponse {
        $validated = $request->validate([
            'current_password' => [
                'required',
                'string',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                self::PASSWORD_COMPLEXITY_RULE,
                'confirmed',
            ],
        ], [
            'password.regex' => 'Password must be at least 8 characters and include a letter, a number, and a special character.',
        ]);

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (
            ! Hash::check(
                $validated['current_password'],
                $user->password
            )
        ) {
            return response()->json([
                'message' => 'The current password is incorrect.',
            ], 422);
        }

        if (
            Hash::check(
                $validated['password'],
                $user->password
            )
        ) {
            return response()->json([
                'message' => 'Your new password must be different from your current password.',
            ], 422);
        }

        DB::transaction(function () use ($user, $validated): void {
            $user->password = Hash::make(
                $validated['password']
            );

            $user->must_change_password = false;
            $user->save();
            $user->tokens()->delete();
        });

        return response()->json([
            'message' => 'Password changed successfully.',
            'user' => $this->userData($user),
        ]);
    }

    public function forgotPassword(
        Request $request
    ): JsonResponse {
        $validated = $request->validate([
            'email' => [
                'required',
                'email',
            ],
        ]);

        $email = strtolower(
            trim($validated['email'])
        );

        $user = User::where(
            'email',
            $email
        )->first();

        if (! $user) {
            return response()->json([
                'message' => 'If the email is registered, a password reset code has been sent.',
            ]);
        }

        DB::table('password_reset_codes')
            ->where('email', $email)
            ->whereNull('used_at')
            ->delete();

        $code = (string) random_int(
            100000,
            999999
        );

        DB::table('password_reset_codes')->insert([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Mail::to($email)->send(
            new PasswordResetCodeMail($code)
        );

        return response()->json([
            'message' => 'If the email is registered, a password reset code has been sent.',
        ]);
    }

    public function resetPassword(
        Request $request
    ): JsonResponse {
        $validated = $request->validate([
            'email' => [
                'required',
                'email',
            ],

            'code' => [
                'required',
                'digits:6',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                self::PASSWORD_COMPLEXITY_RULE,
                'confirmed',
            ],
        ], [
            'password.regex' => 'Password must be at least 8 characters and include a letter, a number, and a special character.',
        ]);

        $email = strtolower(
            trim($validated['email'])
        );

        $resetCode = DB::table(
            'password_reset_codes'
        )
            ->where('email', $email)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $resetCode) {
            return response()->json([
                'message' => 'Invalid or expired reset code.',
            ], 422);
        }

        if (
            now()->greaterThan(
                $resetCode->expires_at
            )
        ) {
            return response()->json([
                'message' => 'This reset code has expired. Please request a new code.',
            ], 422);
        }

        if ($resetCode->attempts >= 5) {
            return response()->json([
                'message' => 'Too many incorrect reset codes. Please request a new code.',
            ], 429);
        }

        if (
            ! Hash::check(
                $validated['code'],
                $resetCode->code_hash
            )
        ) {
            DB::table('password_reset_codes')
                ->where('id', $resetCode->id)
                ->where('attempts', '<', 5)
                ->increment('attempts');

            $attempts = DB::table('password_reset_codes')
                ->where('id', $resetCode->id)
                ->value('attempts');

            if ($attempts >= 5) {
                return response()->json([
                    'message' => 'Too many incorrect reset codes. Please request a new code.',
                ], 429);
            }

            return response()->json([
                'message' => 'The reset code is incorrect.',
            ], 422);
        }

        $user = User::where(
            'email',
            $email
        )->first();

        if (! $user) {
            return response()->json([
                'message' => 'Unable to reset this account.',
            ], 404);
        }

        $user->password = Hash::make(
            $validated['password']
        );

        $user->must_change_password = false;

        $user->save();

        DB::table('password_reset_codes')
            ->where('id', $resetCode->id)
            ->update([
                'used_at' => now(),
                'updated_at' => now(),
            ]);

        $user->tokens()->delete();

        return response()->json([
            'message' => 'Your password has been reset successfully.',
        ]);
    }
}
