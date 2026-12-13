<?php

use App\Http\Controllers\AiDraftController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GuidanceAccountController;
use App\Http\Controllers\GuidanceArchiveController;
use App\Http\Controllers\GuidanceAssessmentController;
use App\Http\Controllers\GuidanceDashboardController;
use App\Http\Controllers\GuidanceInterventionController;
use App\Http\Controllers\GuidanceStudentController;
use App\Http\Controllers\GuidanceViolationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParentDashboardController;
use App\Http\Controllers\ParentViolationController;
use App\Http\Controllers\SecureMediaController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\TeacherStudentController;
use App\Http\Controllers\TeacherViolationController;
use App\Http\Controllers\ViolationEvidenceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::get('/media/stream/{user}/{token}', [
    SecureMediaController::class,
    'stream',
])->name('media.stream')->middleware('signed');

Route::post('/login', [
    AuthController::class,
    'login',
])->middleware('throttle:login');

Route::post('/forgot-password', [
    AuthController::class,
    'forgotPassword',
])->middleware('throttle:password-reset-request');

Route::post('/reset-password', [
    AuthController::class,
    'resetPassword',
])->middleware('throttle:password-reset');

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'password.change.required',
])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Auth
    |--------------------------------------------------------------------------
    */

    Route::get('/me', [
        AuthController::class,
        'me',
    ])->withoutMiddleware('password.change.required');

    Route::post('/logout', [
        AuthController::class,
        'logout',
    ])->withoutMiddleware('password.change.required');

    Route::post('/change-password', [
        AuthController::class,
        'changePassword',
    ])->withoutMiddleware('password.change.required');

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    Route::get('/notifications', [
        NotificationController::class,
        'index',
    ]);

    Route::put('/notifications/{notification}/read', [
        NotificationController::class,
        'markAsRead',
    ]);

    Route::put('/notifications/read-all', [
        NotificationController::class,
        'markAllAsRead',
    ]);

    /*
    |--------------------------------------------------------------------------
    | AI Text Enhancement
    |--------------------------------------------------------------------------
    */

    Route::post('/ai/enhance-draft', [
        AiDraftController::class,
        'enhanceDraft',
    ])->middleware('throttle:20,1');

    /*
    |--------------------------------------------------------------------------
    | Guidance
    |--------------------------------------------------------------------------
    */

    Route::get('/guidance/dashboard', [
        GuidanceDashboardController::class,
        'index',
    ]);

    Route::get('/guidance/students', [
        GuidanceStudentController::class,
        'index',
    ]);

    Route::get('/guidance/students/missing-advisers', [
        GuidanceStudentController::class,
        'missingAdvisers',
    ]);

    Route::get('/guidance/students/{student}', [
        GuidanceStudentController::class,
        'show',
    ]);

    Route::delete('/guidance/students/{student}/parents/{parent}', [
        GuidanceStudentController::class,
        'unlinkParent',
    ]);

    Route::get('/guidance/violations', [
        GuidanceViolationController::class,
        'index',
    ]);

    Route::get('/guidance/violations/students', [
        TeacherViolationController::class,
        'students',
    ])->middleware('throttle:30,1');

    Route::get('/guidance/violations/types', [
        TeacherViolationController::class,
        'types',
    ]);

    Route::post('/guidance/violations', [
        TeacherViolationController::class,
        'store',
    ]);

    Route::put('/guidance/violations/{violation}', [
        GuidanceViolationController::class,
        'update',
    ]);

    Route::get('/violations/{violationId}/evidence', [
        ViolationEvidenceController::class,
        'show',
    ]);

    Route::get('/guidance/violations/{violationId}/evidence', [
        ViolationEvidenceController::class,
        'index',
    ]);

    Route::post('/guidance/violations/{violationId}/evidence', [
        ViolationEvidenceController::class,
        'store',
    ]);

    Route::get('/guidance/violations/{violationId}/evidence/{evidenceId}', [
        ViolationEvidenceController::class,
        'showInvestigation',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Guidance Assessment
    |--------------------------------------------------------------------------
    */

    Route::get('/guidance/assessment-suggestions', [
        GuidanceAssessmentController::class,
        'suggestions',
    ]);

    Route::get('/guidance/assessment-suggestions/{violationId}/review', [
        GuidanceAssessmentController::class,
        'review',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Guidance Interventions
    |--------------------------------------------------------------------------
    */

    Route::get('/guidance/interventions', [
        GuidanceInterventionController::class,
        'index',
    ]);

    Route::post('/guidance/interventions', [
        GuidanceInterventionController::class,
        'store',
    ]);

    Route::put('/guidance/interventions/{intervention}', [
        GuidanceInterventionController::class,
        'update',
    ]);

    Route::get('/guidance/interventions/{intervention}/history', [
        GuidanceInterventionController::class,
        'history',
    ]);

    Route::post('/guidance/interventions/{intervention}/notify-parent', [
        GuidanceInterventionController::class,
        'notifyParent',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Guidance Archive History
    |--------------------------------------------------------------------------
    */

    Route::get('/guidance/archive', [
        GuidanceArchiveController::class,
        'index',
    ]);

    Route::get('/guidance/archive/{student}', [
        GuidanceArchiveController::class,
        'show',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Guidance Account Management
    |--------------------------------------------------------------------------
    */

    Route::get('/guidance/accounts/check-email', [
        GuidanceAccountController::class,
        'checkEmail',
    ]);

    Route::get('/guidance/accounts/active', [
        GuidanceAccountController::class,
        'activeAccounts',
    ]);

    Route::delete('/guidance/accounts/{account}', [
        GuidanceAccountController::class,
        'deactivateAccount',
    ]);

    Route::post('/guidance/accounts/guidance', [
        GuidanceAccountController::class,
        'createGuidance',
    ]);

    Route::post('/guidance/accounts/teacher', [
        GuidanceAccountController::class,
        'createTeacher',
    ]);

    Route::post('/guidance/accounts/parent', [
        GuidanceAccountController::class,
        'createParent',
    ]);

    Route::post('/guidance/accounts/parent/{parent}/resend', [
        GuidanceAccountController::class,
        'resendParentCredentials',
    ]);

    Route::post('/guidance/accounts/{account}/resend', [
        GuidanceAccountController::class,
        'resendManagedAccountCredentials',
    ]);

    Route::post('/guidance/accounts/guidance/bulk', [
        GuidanceAccountController::class,
        'bulkGuidance',
    ]);

    Route::post('/guidance/accounts/teachers/bulk', [
        GuidanceAccountController::class,
        'bulkTeachers',
    ]);

    Route::post('/guidance/accounts/parents/bulk', [
        GuidanceAccountController::class,
        'bulkParents',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Teacher
    |--------------------------------------------------------------------------
    */

    Route::get('/teacher/dashboard', [
        TeacherDashboardController::class,
        'index',
    ]);

    Route::get('/teacher/students', [
        TeacherStudentController::class,
        'index',
    ]);

    Route::post('/teacher/students', [
        TeacherStudentController::class,
        'store',
    ]);

    Route::post('/teacher/students/bulk', [
        TeacherStudentController::class,
        'bulkStore',
    ]);

    Route::put('/teacher/students/{enrollment}', [
        TeacherStudentController::class,
        'update',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Teacher Violations
    |--------------------------------------------------------------------------
    */

    Route::get('/teacher/violations', [
        TeacherViolationController::class,
        'index',
    ]);

    Route::get('/teacher/violations/students', [
        TeacherViolationController::class,
        'students',
    ])->middleware('throttle:30,1');

    Route::get('/teacher/violations/types', [
        TeacherViolationController::class,
        'types',
    ]);

    Route::post('/teacher/violations', [
        TeacherViolationController::class,
        'store',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Parent
    |--------------------------------------------------------------------------
    */

    Route::get('/parent/dashboard', [
        ParentDashboardController::class,
        'index',
    ]);

    Route::get('/parent/violations', [
        ParentViolationController::class,
        'index',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */

    Route::get('/settings/profile', [
        SettingsController::class,
        'profile',
    ]);

    Route::put('/settings/profile', [
        SettingsController::class,
        'updateProfile',
    ]);

    Route::post('/settings/profile/photo', [
        SettingsController::class,
        'updatePhoto',
    ]);

    Route::put('/settings/preferences', [
        SettingsController::class,
        'updatePreferences',
    ]);

});
