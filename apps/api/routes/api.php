<?php

declare(strict_types=1);

use App\Http\Controllers\AppHealthCheckController;
use App\Http\Controllers\KnowledgeBaseController;
use App\Http\Controllers\MobileAuthController;
use App\Http\Controllers\UserPreferencesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/', AppHealthCheckController::class)->name('api.health.root');
Route::match(['get', 'post'], '/up', AppHealthCheckController::class)->name('api.health.up');
Route::match(['get', 'post'], '/health', AppHealthCheckController::class)->name('api.health.check');
Route::match(['get', 'post'], '/ping', [AppHealthCheckController::class, 'ping'])->name('api.health.ping');

// Public Knowledge Base endpoints (tenant-scoped via X-Tenant-ID or ?tenant_id=)
Route::prefix('knowledge-base')->group(static function (): void {
    Route::get('/articles', [KnowledgeBaseController::class, 'index'])->name('kb.articles.index');
    Route::get('/articles/{slug}', [KnowledgeBaseController::class, 'show'])->name('kb.articles.show');
    Route::get('/groups', [KnowledgeBaseController::class, 'groups'])->name('kb.groups.index');
});

// Mobile authentication (requires tenant_identifier: domain or tenant_id)
Route::post('/mobile/login', [MobileAuthController::class, 'login'])->name('mobile.login');

// Mobile authenticated endpoints: tokens live in the tenant schema, so X-Tenant-ID is required
Route::middleware(['tenant.identify', 'auth:sanctum'])->group(static function (): void {
    Route::get('/mobile/me', [MobileAuthController::class, 'me'])->name('mobile.me');
    Route::post('/mobile/logout', [MobileAuthController::class, 'logout'])->name('mobile.logout');
});

Route::middleware('auth:sanctum')->group(static function (): void {
    Route::get('/user', fn (Request $request) => $request->user());
    Route::get('/user/preferences', [UserPreferencesController::class, 'show'])->name('user.preferences.show');
    Route::put('/user/preferences', [UserPreferencesController::class, 'update'])->name('user.preferences.update');

    // Knowledge Base management
    Route::post('/knowledge-base/groups', [KnowledgeBaseController::class, 'storeGroup'])->name('kb.groups.store');
    Route::post('/knowledge-base/articles', [KnowledgeBaseController::class, 'storeArticle'])->name('kb.articles.store');
});
