<?php

declare(strict_types=1);

use App\Http\Controllers\AppHealthCheckController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/', AppHealthCheckController::class)->name('web.health.root');
Route::match(['get', 'post'], '/up', AppHealthCheckController::class)->name('web.health.up');
Route::match(['get', 'post'], '/health', AppHealthCheckController::class)->name('web.health.check');
Route::match(['get', 'post'], '/ping', [AppHealthCheckController::class, 'ping'])->name('web.health.ping');
