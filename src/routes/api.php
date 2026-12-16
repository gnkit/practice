<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Orders\AssignmentBulkController;
use App\Http\Controllers\Api\V1\Orders\AssignmentBulkUpdateController;
use App\Http\Controllers\Api\V1\Orders\AssignmentController;
use App\Http\Controllers\Api\V1\Orders\DiaryController;
use App\Http\Controllers\Api\V1\Orders\DiaryPeriodCorrectionController;
use App\Http\Controllers\Api\V1\Orders\DiaryReviewerController;
use App\Http\Controllers\Api\V1\Orders\DiarySchoolCharacteristicController;
use App\Http\Controllers\Api\V1\Orders\DiaryWeekConfirmationController;
use App\Http\Controllers\Api\V1\Orders\DiaryWeekController;
use App\Http\Controllers\Api\V1\Orders\InstitutionController;
use App\Http\Controllers\Api\V1\Orders\OrderAssignmentController;
use App\Http\Controllers\Api\V1\Orders\OrderController;
use App\Http\Controllers\Api\V1\Orders\OrderGroupController;
use App\Http\Controllers\Api\V1\Orders\OrderGroupStudentController;
use App\Http\Controllers\Api\V1\Orders\OrderSectionController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\Reference\AcademicYearController;
use App\Http\Controllers\Api\V1\Reference\DepartmentController;
use App\Http\Controllers\Api\V1\Reference\FacultyController;
use App\Http\Controllers\Api\V1\Reference\GroupController;
use App\Http\Controllers\Api\V1\Reference\PracticeTypeController;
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
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public liveness/readiness probe. Critical checks drive the status code;
    // a stale worker or scheduler only marks the service degraded.
    Route::get('/health', HealthController::class)
        ->middleware('throttle:60,1')
        ->name('api.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware(['throttle:auth-ip', 'throttle:auth-account']);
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

    Route::middleware(['auth:sanctum', 'active.role', 'account.active', 'password.changed', 'throttle:api'])->group(function (): void {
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
        Route::apiResource('academic-years', AcademicYearController::class)
            ->parameters(['academic-years' => 'academicYear']);
        Route::apiResource('practice-types', PracticeTypeController::class)
            ->parameters(['practice-types' => 'practiceType']);

        Route::get('users', [UserController::class, 'index'])
            ->middleware('throttle:120,1,users-search');
        Route::get('users/export', [UserController::class, 'export'])
            ->middleware('throttle:10,1,users-export');
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::patch('users/{user}', [UserController::class, 'update']);
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles']);
        Route::post('users/{user}/password-reset', [UserController::class, 'resetPassword']);
        Route::post('users/{user}/block', [UserController::class, 'block']);
        Route::post('users/{user}/unblock', [UserController::class, 'unblock']);

        Route::post('users/{user}/invitations', [UserInvitationController::class, 'store']);
        Route::post('users/{user}/invitations/resend', [UserInvitationController::class, 'resend']);
        Route::delete('invitations/{invitation}', [UserInvitationController::class, 'destroy']);

        Route::apiResource('institutions', InstitutionController::class)
            ->parameters(['institutions' => 'institution']);
        Route::apiResource('orders', OrderController::class)
            ->parameters(['orders' => 'order']);
        Route::post('orders/{order}/submit', [OrderController::class, 'submit']);
        Route::post('orders/{order}/approve', [OrderController::class, 'approve']);
        Route::post('orders/{order}/return', [OrderController::class, 'returnToDraft']);
        Route::post('orders/{order}/withdraw', [OrderController::class, 'withdraw']);
        Route::post('orders/{order}/reopen', [OrderController::class, 'reopen']);
        Route::post('orders/{order}/revert-sign', [OrderController::class, 'revertSign']);
        Route::post('orders/{order}/sign', [OrderController::class, 'sign']);
        Route::get('orders/{order}/warnings', [OrderController::class, 'warnings']);
        Route::post('orders/{order}/document/generate', [OrderController::class, 'generate']);
        Route::get('orders/{order}/document/pdf/preview', [OrderController::class, 'previewPdf']);
        Route::get('orders/{order}/document/{format}', [OrderController::class, 'download'])
            ->whereIn('format', ['docx', 'pdf', 'scan']);
        Route::post('orders/{order}/document', [OrderController::class, 'uploadDocument']);
        Route::get('orders/{order}/document', [OrderController::class, 'downloadDocument']);

        Route::post('orders/{order}/sections', [OrderSectionController::class, 'store']);
        Route::put('orders/{order}/sections/order', [OrderSectionController::class, 'reorder']);
        Route::patch('orders/{order}/sections/{section}', [OrderSectionController::class, 'update']);
        Route::delete('orders/{order}/sections/{section}', [OrderSectionController::class, 'destroy']);

        Route::post('orders/{order}/sections/{section}/groups', [OrderGroupController::class, 'store']);
        Route::put('orders/{order}/sections/{section}/groups/order', [OrderGroupController::class, 'reorder']);
        Route::patch('orders/{order}/sections/{section}/groups/{group}', [OrderGroupController::class, 'update']);
        Route::delete('orders/{order}/sections/{section}/groups/{group}', [OrderGroupController::class, 'destroy']);

        Route::post('orders/{order}/groups/{group}/students', [OrderGroupStudentController::class, 'store']);
        Route::post('orders/{order}/groups/{group}/students/bulk', [OrderGroupStudentController::class, 'bulk']);
        Route::patch('orders/{order}/groups/{group}/students/{studentRow}', [OrderGroupStudentController::class, 'update']);
        Route::delete('orders/{order}/groups/{group}/students/{studentRow}', [OrderGroupStudentController::class, 'destroy']);

        Route::post('orders/{order}/assignments/preview', [OrderAssignmentController::class, 'preview'])
            ->middleware('throttle:bulk');
        Route::post('orders/{order}/assignments', [OrderAssignmentController::class, 'store'])
            ->middleware('throttle:bulk');

        Route::post('assignments/bulk/preview', [AssignmentBulkController::class, 'preview'])
            ->middleware('throttle:bulk');
        Route::post('assignments/bulk', [AssignmentBulkController::class, 'store'])
            ->middleware('throttle:bulk');
        Route::post('assignments/bulk-update/preview', [AssignmentBulkUpdateController::class, 'preview'])
            ->middleware('throttle:bulk');
        Route::post('assignments/bulk-update', [AssignmentBulkUpdateController::class, 'store'])
            ->middleware('throttle:bulk');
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
            ->middleware('throttle:reviewer-invite-iin');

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
        Route::put('diary-weeks/{week}/confirmation', [DiaryWeekConfirmationController::class, 'update']);
        Route::delete('diary-weeks/{week}/confirmation', [DiaryWeekConfirmationController::class, 'destroy']);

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
                ->middleware('throttle:report-export-create');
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

        Route::get('audit-logs', [AuditLogController::class, 'index']);

        Route::get('imports', [ImportController::class, 'index']);
        Route::post('imports/{type}', [ImportController::class, 'store'])
            ->whereIn('type', UserImportService::TYPES)
            ->middleware('throttle:10,1,import-preview');
        Route::get('imports/{batch}', [ImportController::class, 'show'])->whereNumber('batch');
        Route::post('imports/{batch}/commit', [ImportController::class, 'commit'])->whereNumber('batch');
    });
});
