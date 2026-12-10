<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Orders\AssignmentBulkController;
use App\Http\Controllers\Api\V1\Orders\AssignmentController;
use App\Http\Controllers\Api\V1\Orders\DiaryController;
use App\Http\Controllers\Api\V1\Orders\DiaryPeriodCorrectionController;
use App\Http\Controllers\Api\V1\Orders\DiaryReviewerController;
use App\Http\Controllers\Api\V1\Orders\DiarySchoolCharacteristicController;
use App\Http\Controllers\Api\V1\Orders\DiarySchoolConfirmationController;
use App\Http\Controllers\Api\V1\Orders\DiaryWeekController;
use App\Http\Controllers\Api\V1\Orders\InstitutionController;
use App\Http\Controllers\Api\V1\Orders\OrderController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\Reference\DepartmentController;
use App\Http\Controllers\Api\V1\Reference\FacultyController;
use App\Http\Controllers\Api\V1\Reference\GroupController;
use App\Http\Controllers\Api\V1\Reference\ProgramController;
use App\Http\Controllers\Api\V1\Reference\ProgramGroupController;
use App\Http\Controllers\Api\V1\Reports\FacultyProgressController;
use App\Http\Controllers\Api\V1\Reports\GradeSheetController;
use App\Http\Controllers\Api\V1\Reports\PerformanceReportController;
use App\Http\Controllers\Api\V1\Reports\ReportExportController;
use App\Http\Controllers\Api\V1\Reports\ReportFilterController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SlaSummaryController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserInvitationController;
use App\Services\Imports\UserImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function (): JsonResponse {
        $checks = ['database' => true, 'queue_table' => true];

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $checks['database'] = false;
        }

        try {
            DB::table('jobs')->count();
        } catch (Throwable) {
            $checks['queue_table'] = false;
        }

        $healthy = $checks['database'] && $checks['queue_table'];

        return response()->json([
            'status' => $healthy ? 'ok' : 'error',
            'service' => 'practice-api',
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    })->name('api.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:auth-ip');
        Route::post('/activate', [AuthController::class, 'activate'])
            ->middleware(['throttle:auth-ip', 'throttle:auth-code']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword'])
            ->middleware(['throttle:auth-ip', 'throttle:auth-code']);
        Route::post('/set-password', [AuthController::class, 'setPassword'])
            ->middleware('throttle:auth-ip');

        Route::middleware('auth:sanctum')->group(function (): void {
            // Always reachable: the user must be able to leave a session.
            Route::post('/logout', [AuthController::class, 'logout']);

            Route::middleware(['active.role', 'account.active'])->group(function (): void {
                // Reachable while a password change is pending, so the SPA can
                // resolve the current user before redirecting to /password.
                Route::get('/me', [AuthController::class, 'me']);

                // Reachable while a password change is pending by definition.
                Route::post('/password', [AuthController::class, 'changePassword']);

                // The switcher and profile edits are not available on the
                // password-change screen.
                Route::middleware('password.changed')->group(function (): void {
                    Route::patch('/me', [ProfileController::class, 'update']);
                    Route::put('/active-role', [AuthController::class, 'switchRole']);
                });
            });
        });
    });

    Route::middleware(['auth:sanctum', 'active.role', 'account.active', 'password.changed'])->group(function (): void {
        Route::get('dashboard', [DashboardController::class, 'index'])
            ->middleware('throttle:60,1,dashboard');

        Route::apiResource('faculties', FacultyController::class)
            ->parameters(['faculties' => 'faculty']);
        Route::apiResource('departments', DepartmentController::class)
            ->parameters(['departments' => 'department']);
        Route::apiResource('programs', ProgramController::class)
            ->parameters(['programs' => 'program']);
        Route::apiResource('program-groups', ProgramGroupController::class)
            ->parameters(['program-groups' => 'program_group']);
        Route::apiResource('groups', GroupController::class)
            ->parameters(['groups' => 'group']);

        Route::get('users', [UserController::class, 'index'])
            ->middleware('throttle:120,1,users-search');
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::patch('users/{user}', [UserController::class, 'update']);
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles']);
        Route::post('users/{user}/block', [UserController::class, 'block']);
        Route::post('users/{user}/unblock', [UserController::class, 'unblock']);

        Route::post('users/{user}/invitations', [UserInvitationController::class, 'store']);
        Route::post('users/{user}/invitations/resend', [UserInvitationController::class, 'resend']);
        Route::delete('invitations/{invitation}', [UserInvitationController::class, 'destroy']);

        Route::apiResource('institutions', InstitutionController::class)
            ->parameters(['institutions' => 'institution']);
        Route::apiResource('orders', OrderController::class)
            ->parameters(['orders' => 'order']);
        Route::post('orders/{order}/document', [OrderController::class, 'uploadDocument']);
        Route::get('orders/{order}/document', [OrderController::class, 'downloadDocument']);
        Route::post('assignments/bulk/preview', [AssignmentBulkController::class, 'preview']);
        Route::post('assignments/bulk', [AssignmentBulkController::class, 'store']);
        Route::apiResource('assignments', AssignmentController::class)
            ->parameters(['assignments' => 'assignment']);

        Route::get('diaries', [DiaryController::class, 'index']);
        Route::post('diaries/open-submission/bulk', [DiaryWeekController::class, 'openSubmissionBulk']);
        Route::get('diaries/{diary}', [DiaryController::class, 'show']);
        Route::patch('diaries/{diary}', [DiaryController::class, 'update']);
        Route::post('diaries/{diary}/period-correction', [DiaryPeriodCorrectionController::class, 'store']);
        Route::post('diaries/{diary}/publish', [DiaryController::class, 'publish']);
        Route::post('diaries/{diary}/school-characteristic/file', [DiarySchoolCharacteristicController::class, 'upload']);
        Route::get('diaries/{diary}/school-characteristic/file', [DiarySchoolCharacteristicController::class, 'download']);
        Route::delete('diaries/{diary}/school-characteristic/file', [DiarySchoolCharacteristicController::class, 'deleteFile']);
        Route::post('diaries/{diary}/reviewers', [DiaryReviewerController::class, 'store']);
        Route::get('diaries/{diary}/reviewer-options', [DiaryReviewerController::class, 'options'])
            ->middleware('throttle:60,1,reviewer-options');
        Route::get('diaries/{diary}/reviewer-lookup', [DiaryReviewerController::class, 'lookup'])
            ->middleware('throttle:20,1,reviewer-lookup');
        Route::post('diaries/{diary}/reviewers/by-iin', [DiaryReviewerController::class, 'inviteByIin'])
            ->middleware('throttle:10,1440,reviewer-invite-iin');

        Route::patch('diary-reviewers/{reviewer}', [DiaryReviewerController::class, 'update']);
        Route::delete('diary-reviewers/{reviewer}', [DiaryReviewerController::class, 'destroy']);
        Route::post('diary-reviewers/{reviewer}/regrade', [DiaryReviewerController::class, 'regrade']);

        Route::patch('diary-weeks/{week}', [DiaryWeekController::class, 'update']);
        Route::post('diary-weeks/{week}/submit', [DiaryWeekController::class, 'submit']);
        Route::post('diary-weeks/{week}/check', [DiaryWeekController::class, 'check']);
        Route::post('diary-weeks/{week}/return', [DiaryWeekController::class, 'returnWeek']);
        Route::post('diary-weeks/{week}/report', [DiaryWeekController::class, 'uploadReport']);
        Route::delete('diary-weeks/{week}/report', [DiaryWeekController::class, 'deleteReport']);
        Route::get('diary-weeks/{week}/report/download', [DiaryWeekController::class, 'downloadReport']);
        Route::post('diary-weeks/{week}/open-submission', [DiaryWeekController::class, 'openSubmission']);
        Route::delete('diary-weeks/{week}/open-submission', [DiaryWeekController::class, 'closeSubmission']);
        Route::put('diary-weeks/{week}/school-confirmation', [DiarySchoolConfirmationController::class, 'update']);
        Route::delete('diary-weeks/{week}/school-confirmation', [DiarySchoolConfirmationController::class, 'destroy']);

        Route::prefix('reports')->group(function (): void {
            Route::get('filters', [ReportFilterController::class, 'index'])
                ->middleware('throttle:60,1,reports-read');
            Route::get('performance', [PerformanceReportController::class, 'index'])
                ->middleware('throttle:60,1,reports-read');
            Route::get('performance/export', [PerformanceReportController::class, 'export'])
                ->middleware('throttle:10,1,report-export');
            Route::get('grade-sheet', [GradeSheetController::class, 'index'])
                ->middleware('throttle:60,1,reports-read');
            Route::get('grade-sheet/export', [GradeSheetController::class, 'export'])
                ->middleware('throttle:10,1,report-export');
            Route::get('faculty-progress', [FacultyProgressController::class, 'index'])
                ->middleware('throttle:60,1,reports-read');
            Route::get('faculty-progress/export', [FacultyProgressController::class, 'export'])
                ->middleware('throttle:10,1,report-export');
            Route::post('{report}/exports', [ReportExportController::class, 'store'])
                ->whereIn('report', ['performance', 'grade-sheet', 'faculty-progress'])
                ->middleware('throttle:10,1,report-export');
            Route::get('exports/{export}', [ReportExportController::class, 'show'])
                ->whereNumber('export');
            Route::get('exports/{export}/download', [ReportExportController::class, 'downloadFile'])
                ->whereNumber('export');
        });

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereUuid('notification');

        Route::get('sla/summary', [SlaSummaryController::class, 'index'])
            ->middleware('throttle:60,1,sla');

        Route::get('roles', [RoleController::class, 'index']);
        Route::get('roles/options', [RoleController::class, 'options']);
        Route::get('permissions', [RoleController::class, 'permissions']);
        Route::put('roles/matrix', [RoleController::class, 'updateMatrix']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::patch('roles/{role}', [RoleController::class, 'update'])->whereNumber('role');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role');

        Route::get('imports', [ImportController::class, 'index']);
        Route::post('imports/{type}', [ImportController::class, 'store'])
            ->whereIn('type', UserImportService::TYPES)
            ->middleware('throttle:10,1,import-preview');
        Route::get('imports/{batch}', [ImportController::class, 'show'])->whereNumber('batch');
        Route::post('imports/{batch}/commit', [ImportController::class, 'commit'])->whereNumber('batch');
    });
});
