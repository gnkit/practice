<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Reference\DepartmentController;
use App\Http\Controllers\Api\V1\Reference\FacultyController;
use App\Http\Controllers\Api\V1\Reference\GroupController;
use App\Http\Controllers\Api\V1\Reference\ProgramController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function (): JsonResponse {
        return response()->json([
            'status' => 'ok',
            'service' => 'practice-api',
            'time' => now()->toIso8601String(),
        ]);
    })->name('api.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/activate', [AuthController::class, 'activate'])->middleware('throttle:10,1');

        Route::middleware('auth:sanctum')->group(function (): void {
            // Always reachable: the user must be able to leave a session.
            Route::post('/logout', [AuthController::class, 'logout']);

            Route::middleware('account.active')->group(function (): void {
                // Reachable while a password change is pending, so the SPA can
                // resolve the current user before redirecting to /password.
                Route::get('/me', [AuthController::class, 'me']);

                // Reachable while a password change is pending by definition.
                Route::post('/password', [AuthController::class, 'changePassword']);
            });
        });
    });

    Route::middleware(['auth:sanctum', 'account.active', 'password.changed'])->group(function (): void {
        Route::apiResource('faculties', FacultyController::class)
            ->parameters(['faculties' => 'faculty']);
        Route::apiResource('departments', DepartmentController::class)
            ->parameters(['departments' => 'department']);
        Route::apiResource('programs', ProgramController::class)
            ->parameters(['programs' => 'program']);
        Route::apiResource('groups', GroupController::class)
            ->parameters(['groups' => 'group']);
    });
});
