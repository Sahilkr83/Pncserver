<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\ControlX\Http\Controllers\AgentController;
use Paymenter\Extensions\Others\ControlX\Http\Controllers\ClientController;
use Paymenter\Extensions\Others\ControlX\Http\Controllers\DashboardController;
use Paymenter\Extensions\Others\ControlX\Http\Controllers\DownloadController;
use Paymenter\Extensions\Others\ControlX\Http\Middleware\AuthenticateAgent;

/*
 * Agent API. These routes use no session / cookie / CSRF middleware on purpose:
 * agents authenticate with a per-agent bearer credential (see AuthenticateAgent).
 */
Route::prefix('api/controlx/v1')->name('controlx.api.')->group(function () {
    Route::post('pair', [AgentController::class, 'pair'])
        ->middleware('throttle:controlx-pair')->name('pair');

    Route::middleware(['throttle:controlx-agent', AuthenticateAgent::class])->group(function () {
        Route::post('heartbeat', [AgentController::class, 'heartbeat'])->name('heartbeat');
        Route::post('metrics', [AgentController::class, 'metrics'])->name('metrics');
        Route::get('commands/next', [AgentController::class, 'nextCommand'])->name('commands.next');
        Route::post('commands/{id}/result', [AgentController::class, 'commandResult'])->name('commands.result');
    });
});

// Public, hash-verified downloads for the one-command installer.
Route::prefix('controlx/dl')->middleware('throttle:controlx-download')->name('controlx.dl.')->group(function () {
    Route::get('install.sh', [DownloadController::class, 'installer'])->name('installer');
    Route::get('controlx-agent-{version}.tar.gz', [DownloadController::class, 'agent'])
        ->where('version', '[0-9A-Za-z.+-]+')->name('agent');
});

// Admin-only helpers (normal Paymenter admin session + permission check inside the controllers).
Route::middleware(['web', 'auth'])->prefix('controlx/admin')->name('controlx.admin.')->group(function () {
    Route::get('vps/{vps}/series', [DashboardController::class, 'series'])->whereNumber('vps')->name('series');
    Route::get('assets/chart.umd.js', [DownloadController::class, 'chartJs'])->name('chartjs');
});

// Customer pages: the user only ever reaches VPS an administrator gave them access to (checked in the controller).
Route::middleware(['web', 'auth'])->prefix('controlx/my')->name('controlx.my.')->group(function () {
    Route::get('/', [ClientController::class, 'index'])->name('index');
    Route::get('{vps}', [ClientController::class, 'show'])->whereNumber('vps')->name('show');
    Route::get('{vps}/state', [ClientController::class, 'state'])->whereNumber('vps')->middleware('throttle:60,1')->name('state');
    Route::post('{vps}/restart', [ClientController::class, 'restart'])->whereNumber('vps')->middleware('throttle:5,1')->name('restart');
    Route::post('{vps}/rename', [ClientController::class, 'rename'])->whereNumber('vps')->middleware('throttle:10,1')->name('rename');
    Route::post('{vps}/disconnect', [ClientController::class, 'disconnect'])->whereNumber('vps')->middleware('throttle:5,1')->name('disconnect');
    Route::post('{vps}/connect', [ClientController::class, 'connect'])->whereNumber('vps')->middleware('throttle:5,1')->name('connect');
    Route::post('{vps}/password', [ClientController::class, 'password'])->whereNumber('vps')->middleware('throttle:5,1')->name('password');
});
