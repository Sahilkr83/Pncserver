<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Controllers\ConsoleController;
use Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;

/*
 * Friendly redirect for the admin overview page.
 */
Route::redirect('/admin/proxmoxve', '/admin/proxmox-overview', 301);

/*
 * Admin chromeless console popup (respects customer privacy preference).
 */
Route::group(['middleware' => ['web', 'auth'], 'prefix' => '/admin'], function () {
    Route::get('/proxmoxve-servers/{server}/console', [ConsoleController::class, 'show'])
        ->name('proxmoxve.admin.console')
        ->middleware('can:update,server');
});

/*
 * Client-area server management pages. Ownership is enforced twice:
 * the `can:view,service` middleware (ServicePolicy: owner or staff) and again
 * inside each Livewire component on mount (abort 404 on mismatch).
 *
 * Route names are the public contract for getActions()/nav hooks — do not rename.
 */
Route::group(['middleware' => ['web', 'auth', 'can:view,service'], 'prefix' => '/proxmoxve/{service}', 'as' => 'proxmoxve.'], function () {
    Route::get('/', Client\Overview::class)->name('overview');
    Route::get('/console', Client\Console::class)->name('console');
    Route::get('/console/popup', Client\Console::class)->name('console-popup');
    Route::get('/graphs', Client\Graphs::class)->name('graphs');
    Route::get('/backups', Client\Backups::class)->name('backups');
    Route::get('/snapshots', Client\Snapshots::class)->name('snapshots');
    Route::get('/network', Client\Network::class)->name('network');
    Route::get('/firewall', Client\Firewall::class)->name('firewall');
    Route::get('/reinstall', Client\Reinstall::class)->name('reinstall');
    Route::get('/settings', Client\Settings::class)->name('settings');
    Route::get('/tasks', Client\Tasks::class)->name('tasks');
});
