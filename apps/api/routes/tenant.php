<?php

declare(strict_types=1);

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\FaqArticleController;
use App\Http\Controllers\PublicFaqController;
use App\Http\Controllers\PublicTicketController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\SlaBusinessHoursController;
use App\Http\Controllers\SlaPolicyController;
use App\Http\Controllers\SlaTemplateController;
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

// Published FAQ for the portal visitors: read-only, so it stays reachable when the subscription expired.
Route::prefix('public/faq')->middleware('throttle:60,1')->group(static function (): void {
    Route::get('categories', [PublicFaqController::class, 'categories'])->name('tenant.public.faq.categories');
    Route::get('articles', [PublicFaqController::class, 'index'])->name('tenant.public.faq.articles.index');
    Route::get('articles/{slug}', [PublicFaqController::class, 'show'])->name('tenant.public.faq.articles.show');
});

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

        Route::post('tickets/{ticket}/service-orders', [ServiceOrderController::class, 'convert'])
            ->name('tenant.tickets.service-orders.store');
        Route::get('service-orders', [ServiceOrderController::class, 'index'])->name('tenant.service-orders.index');
        Route::get('service-orders/{service_order}', [ServiceOrderController::class, 'show'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.show');
        Route::put('service-orders/{service_order}/schedule', [ServiceOrderController::class, 'schedule'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.schedule');
        Route::post('service-orders/{service_order}/start', [ServiceOrderController::class, 'start'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.start');
        Route::put('service-orders/{service_order}/draft', [ServiceOrderController::class, 'draft'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.draft');
        Route::get('service-orders/{service_order}/photos', [ServiceOrderController::class, 'photos'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.photos.index');
        Route::post('service-orders/{service_order}/photos', [ServiceOrderController::class, 'storePhoto'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.photos.store');
        Route::delete('service-orders/{service_order}/photos/{attachment}', [ServiceOrderController::class, 'destroyPhoto'])
            ->whereNumber(['service_order', 'attachment'])
            ->name('tenant.service-orders.photos.destroy');
        Route::put('service-orders/{service_order}/signature', [ServiceOrderController::class, 'signature'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.signature');
        Route::get('service-orders/{service_order}/pdf', [ServiceOrderController::class, 'pdf'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.pdf');
        Route::post('service-orders/{service_order}/complete', [ServiceOrderController::class, 'complete'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.complete');
        Route::post('service-orders/{service_order}/cancel', [ServiceOrderController::class, 'cancel'])
            ->whereNumber('service_order')
            ->name('tenant.service-orders.cancel');

        Route::get('faq/articles', [FaqArticleController::class, 'index'])->name('tenant.faq.articles.index');
        Route::post('faq/articles', [FaqArticleController::class, 'store'])->name('tenant.faq.articles.store');
        Route::get('faq/articles/{slug}', [FaqArticleController::class, 'show'])->name('tenant.faq.articles.show');
        Route::put('faq/articles/{article}', [FaqArticleController::class, 'update'])
            ->whereNumber('article')
            ->name('tenant.faq.articles.update');
        Route::delete('faq/articles/{article}', [FaqArticleController::class, 'destroy'])
            ->whereNumber('article')
            ->name('tenant.faq.articles.destroy');
        Route::post('faq/articles/{article}/publish', [FaqArticleController::class, 'publish'])
            ->whereNumber('article')
            ->name('tenant.faq.articles.publish');
        Route::post('faq/articles/{article}/unpublish', [FaqArticleController::class, 'unpublish'])
            ->whereNumber('article')
            ->name('tenant.faq.articles.unpublish');

        Route::apiResource('sla-policies', SlaPolicyController::class)->names('tenant.sla-policies');
        Route::post('sla-policies/{sla_policy}/default', [SlaPolicyController::class, 'setDefault'])
            ->name('tenant.sla-policies.default');
        Route::get('sla/templates', [SlaTemplateController::class, 'index'])->name('tenant.sla.templates.index');
        Route::post('sla/templates/import', [SlaTemplateController::class, 'import'])->name('tenant.sla.templates.import');
        Route::get('sla/business-hours', [SlaBusinessHoursController::class, 'show'])->name('tenant.sla.business-hours.show');
        Route::put('sla/business-hours', [SlaBusinessHoursController::class, 'update'])
            ->name('tenant.sla.business-hours.update');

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
