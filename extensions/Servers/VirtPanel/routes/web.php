<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Services\MonitorService;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Controllers\ConsoleController;
use Paymenter\Extensions\Servers\VirtPanel\Http\Controllers\InviteController;
use Paymenter\Extensions\Servers\VirtPanel\Http\Middleware\EnsureServiceAccess;
use Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

/*
 * Friendly redirect for the admin overview page.
 */
Route::redirect('/admin/virtpanel', '/admin/virtpanel-overview', 301);

/*
 * Optional external cron trigger for the monitor (traffic, alerts, DDoS auto-protect),
 * for installs where the Laravel scheduler cannot be used:
 *   * * * * * curl -fsS https://YOUR-PANEL/virtpanel/monitor/<token> >/dev/null
 * The token is shown under VirtPanel → Monitoring. Constant-time compare, throttled.
 */
Route::get('/virtpanel/monitor/{token}', function (string $token) {
    $expected = (string) Setting::get('monitor_cron_token', '');

    if ($expected === '' || !hash_equals($expected, $token)) {
        abort(404);
    }

    return response()->json((new MonitorService)->run());
})->middleware(['web', 'throttle:30,1'])->name('virtpanel.monitor-cron');

/*
 * Admin chromeless console popup (respects customer privacy preference).
 */
Route::group(['middleware' => ['web', 'auth'], 'prefix' => '/admin'], function () {
    Route::get('/virtpanel-servers/{server}/console', [ConsoleController::class, 'show'])
        ->name('virtpanel.admin.console')
        ->middleware('can:update,server');
});

/*
 * Shared access. Declared before the /virtpanel/{service} group so that {service} cannot
 * swallow "shared" / "invite".
 *   - /virtpanel/shared          servers other people shared with the logged-in user
 *   - /virtpanel/invite/{token}  link from the invitation e-mail (login required)
 */
Route::group(['middleware' => ['web', 'auth']], function () {
    Route::get('/virtpanel/shared', Client\Shared::class)->name('virtpanel.shared');
    Route::get('/virtpanel/invite/{token}', [InviteController::class, 'accept'])
        ->middleware('throttle:20,1')
        ->name('virtpanel.invite');
});

/*
 * Client-area server management pages. Access is enforced twice: the
 * EnsureServiceAccess middleware (owner, staff, or a user the owner shared the service
 * with) and again inside each Livewire component on mount and on every update, where a
 * shared user is also held to the permissions the owner ticked.
 *
 * Route names are the public contract for getActions()/nav hooks — do not rename.
 */
Route::group(['middleware' => ['web', 'auth', EnsureServiceAccess::class], 'prefix' => '/virtpanel/{service}', 'as' => 'virtpanel.'], function () {
    Route::get('/', Client\Overview::class)->name('overview');
    Route::get('/console', Client\Console::class)->name('console');
    // The standalone popup page rendered without styling inside the Citadel theme layout,
    // so the old popup URL (header button, tab, bookmarks) now lands on the normal console page.
    Route::get('/console/popup', fn (\App\Models\Service $service) => redirect()->route('virtpanel.console', $service))->name('console-popup');
    Route::get('/graphs', Client\Graphs::class)->name('graphs');
    Route::get('/backups', Client\Backups::class)->name('backups');
    Route::get('/snapshots', Client\Snapshots::class)->name('snapshots');
    Route::get('/network', Client\Network::class)->name('network');
    Route::get('/firewall', Client\Firewall::class)->name('firewall');
    Route::get('/reinstall', Client\Reinstall::class)->name('reinstall');
    Route::get('/settings', Client\Settings::class)->name('settings');
    Route::get('/tasks', Client\Tasks::class)->name('tasks');
    Route::get('/traffic', Client\Traffic::class)->name('traffic');
    Route::get('/alerts', Client\Alerts::class)->name('alerts');
    Route::get('/access', Client\Access::class)->name('access');
});
