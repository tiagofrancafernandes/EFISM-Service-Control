<?php

declare(strict_types=1);

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\TenantAuthController;
use App\Http\Controllers\TenantUserController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Every route here runs inside the tenant schema (IdentifyTenant is applied in bootstrap/app.php).
 * Authentication stays reachable for expired subscriptions so users can still sign in read-only.
 */
Route::prefix('auth')->group(static function (): void {
    Route::post('/login', [TenantAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('tenant.auth.login');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/me', [TenantAuthController::class, 'me'])->name('tenant.auth.me');
        Route::post('/logout', [TenantAuthController::class, 'logout'])->name('tenant.auth.logout');
    });
});

Route::middleware('tenant.subscription')->group(static function (): void {
    Route::middleware('auth:sanctum')->apiResource('users', TenantUserController::class)
        ->names('tenant.users');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::apiResource('customers', CustomerController::class)->names('tenant.customers');
        Route::apiResource('departments', DepartmentController::class)->names('tenant.departments');
        Route::put('departments/{department}/users', [DepartmentController::class, 'syncUsers'])
            ->name('tenant.departments.users.sync');
    });

    Route::get('/profile', static fn (): JsonResponse => response()->json([
        'message' => 'Tenant profile endpoint',
    ]));

    Route::post('/resources', static fn (Request $request): JsonResponse => response()->json([
        'message' => 'Resource created successfully',
        'resource_id' => 'res_demo_' . uniqid(),
    ], 201));
});
