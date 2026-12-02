<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\PterodactylDashboard\Http\Controllers\DashboardController;

Route::middleware(['web', 'auth'])
    ->prefix('game-dashboard')
    ->name('pterodash.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');
        Route::get('/services/{service}/resources', [DashboardController::class, 'resources'])
            ->whereNumber('service')->middleware('throttle:60,1')->name('resources');
        Route::post('/services/{service}/power', [DashboardController::class, 'power'])
            ->whereNumber('service')->middleware('throttle:10,1')->name('power');
    });
