<?php

declare(strict_types=1);

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PublicTicketController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TenantAuthController;
use App\Http\Controllers\TenantUserController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketServiceRecordController;
use App\Http\Controllers\TicketTimelineController;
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

// Read-only public lookup for the requester: stays reachable even when the subscription expired.
Route::post('public/tickets/lookup', [PublicTicketController::class, 'lookup'])
    ->middleware('throttle:30,1')
    ->name('tenant.public.tickets.lookup');

Route::middleware('tenant.subscription')->group(static function (): void {
    Route::middleware('auth:sanctum')->apiResource('users', TenantUserController::class)
        ->names('tenant.users');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::apiResource('customers', CustomerController::class)->names('tenant.customers');
        Route::apiResource('departments', DepartmentController::class)->names('tenant.departments');
        Route::put('departments/{department}/users', [DepartmentController::class, 'syncUsers'])
            ->name('tenant.departments.users.sync');

        Route::apiResource('categories', CategoryController::class)->names('tenant.categories');
        Route::apiResource('tags', TagController::class)->only(['index', 'store', 'destroy'])
            ->names('tenant.tags');

        Route::apiResource('tickets', TicketController::class)->names('tenant.tickets');
        Route::post('tickets/{ticket}/status', [TicketController::class, 'changeStatus'])
            ->name('tenant.tickets.status');
        Route::put('tickets/{ticket}/assignee', [TicketController::class, 'assign'])
            ->name('tenant.tickets.assignee');

        Route::get('tickets/{ticket}/timeline', [TicketTimelineController::class, 'index'])
            ->name('tenant.tickets.timeline.index');
        Route::get('tickets/{ticket}/timeline/{entry}', [TicketTimelineController::class, 'show'])
            ->whereNumber('entry')
            ->name('tenant.tickets.timeline.show');
        Route::post('tickets/{ticket}/replies', [TicketTimelineController::class, 'reply'])
            ->name('tenant.tickets.replies.store');
        Route::post('tickets/{ticket}/notes', [TicketTimelineController::class, 'note'])
            ->name('tenant.tickets.notes.store');
        Route::get('tickets/{ticket}/service-records', [TicketServiceRecordController::class, 'index'])
            ->name('tenant.tickets.service-records.index');
        Route::post('tickets/{ticket}/service-records', [TicketServiceRecordController::class, 'store'])
            ->name('tenant.tickets.service-records.store');

        Route::apiResource('attachments', AttachmentController::class)
            ->only(['index', 'store', 'show', 'destroy'])
            ->names('tenant.attachments');
        Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])
            ->name('tenant.attachments.download');
        Route::get('attachments/{attachment}/url', [AttachmentController::class, 'temporaryUrl'])
            ->name('tenant.attachments.url');
    });

    Route::get('/profile', static fn (): JsonResponse => response()->json([
        'message' => 'Tenant profile endpoint',
    ]));

    Route::post('/resources', static fn (Request $request): JsonResponse => response()->json([
        'message' => 'Resource created successfully',
        'resource_id' => 'res_demo_' . uniqid(),
    ], 201));
});
