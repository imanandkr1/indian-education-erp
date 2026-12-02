<?php

declare(strict_types=1);

use App\Http\Controllers\Api\HealthController;
use App\Modules\Academic\Http\Controllers\Api\V1\AcademicCalendarController;
use App\Modules\IAM\Http\Controllers\Api\V1\AuthController;
use App\Modules\IAM\Http\Controllers\Api\V1\WebhookReceiverController;
use App\Modules\Student\Http\Controllers\Api\V1\GuardianPortalController;
use App\Modules\TimetableAttendance\Http\Controllers\Api\V1\OfflineAttendanceController;
use App\Modules\TimetableAttendance\Http\Controllers\Api\V1\TimetableController;
use App\Support\Tenancy\Middleware\InitializeTenancyForMode;
use App\Support\Tenancy\Middleware\WebhookTenantResolverMiddleware;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

/**
 * Public system health probe (GET /api/health).
 */
Route::get('/health', [HealthController::class, 'check'])->name('api.health');

/**
 * Tenant-aware API v1 Authentication Endpoints (SaaS & Standalone).
 */
Route::prefix('v1')
    ->middleware([InitializeTenancyForMode::class])
    ->group(function (): void {
        Route::prefix('auth')->group(function (): void {
            Route::post('/login', [AuthController::class, 'login'])
                ->middleware('throttle:erp-auth')
                ->name('api.v1.auth.login');

            Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor'])
                ->middleware('throttle:erp-auth')
                ->name('api.v1.auth.2fa.verify');

            Route::middleware(['auth:sanctum', 'throttle:erp-api'])->group(function (): void {
                Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
                Route::post('/refresh', [AuthController::class, 'refresh'])->name('api.v1.auth.refresh');
                Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            });
        });

        Route::middleware(['auth:sanctum', 'throttle:erp-api'])->group(function (): void {
            Route::get('/calendar/events', [AcademicCalendarController::class, 'index'])
                ->name('api.v1.calendar.events');

            Route::get('/guardian/children', [GuardianPortalController::class, 'children'])
                ->name('api.v1.guardian.children');

            Route::get('/consents', [GuardianPortalController::class, 'consentsIndex'])
                ->name('api.v1.consents.index');

            Route::put('/consents', [GuardianPortalController::class, 'consentsUpdate'])
                ->name('api.v1.consents.update');

            Route::get('/timetable/my-schedule', [TimetableController::class, 'mySchedule'])
                ->name('api.v1.timetable.my-schedule');

            Route::get('/timetable/child/{student_id}', [TimetableController::class, 'childSchedule'])
                ->name('api.v1.timetable.child');

            Route::get('/attendance/offline-roster', [OfflineAttendanceController::class, 'offlineRoster'])
                ->name('api.v1.attendance.offline-roster');

            Route::post('/attendance/offline-sync', [OfflineAttendanceController::class, 'offlineSync'])
                ->name('api.v1.attendance.offline-sync');

            Route::post('/attendance/post-lock-requests', [OfflineAttendanceController::class, 'submitPostLockRequest'])
                ->name('api.v1.attendance.post-lock-requests');

            Route::get('/attendance/child/{student_id}', [OfflineAttendanceController::class, 'childAttendance'])
                ->name('api.v1.attendance.child');
        });
    });

/**
 * Pattern A/B/C Incoming Webhooks (HMAC verified BEFORE Tenant DB initialization).
 */
Route::prefix('v1/webhooks')
    ->middleware([WebhookTenantResolverMiddleware::class, 'throttle:erp-webhook'])
    ->group(function (): void {
        Route::post('/payments/{provider}/{tenant_uuid?}', [WebhookReceiverController::class, 'handle'])
            ->name('api.v1.webhooks.payments');

        Route::post('/communications/{provider}', [WebhookReceiverController::class, 'handle'])
            ->name('api.v1.webhooks.communications');
    });
