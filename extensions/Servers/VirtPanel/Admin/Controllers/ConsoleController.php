<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Controllers;

use App\Exceptions\DisplayException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Models\UserPreference;
use Paymenter\Extensions\Servers\VirtPanel\Services\ConsoleService;

class ConsoleController
{
    /**
     * Render a chromeless noVNC console for an admin.
     *
     * Respects the customer privacy preference that blocks admin console access.
     */
    public function show(Request $request, Server $server)
    {
        $user = $request->user();

        if (!$user?->hasPermission('admin.virtpanel.view')) {
            abort(403);
        }

        $serviceUser = $server->service?->user;
        if ($serviceUser && UserPreference::blocksAdminConsole($serviceUser)) {
            abort(403, 'The customer has disabled admin console access for this server.');
        }

        if (!$server->cluster->console_enabled || !$server->cluster->feature('console')) {
            return view('virtpanel::admin.console-unavailable', [
                'server' => $server,
                'title' => __('virtpanel::virtpanel.console_disabled_title'),
                'body' => __('virtpanel::virtpanel.console_disabled_body'),
            ]);
        }

        $key = 'virtpanel-admin-console:' . $user->id . ':' . $server->id;

        // Same admin-configurable console budget as the client console.
        $max = (int) (Setting::get('rate_limit_console_max_attempts') ?? 6);
        $decay = (int) (Setting::get('rate_limit_console_decay_seconds') ?? 60);

        if ($max > 0 && RateLimiter::tooManyAttempts($key, $max)) {
            throw new DisplayException('Too many console attempts — please wait ' . RateLimiter::availableIn($key) . ' seconds.');
        }

        if ($max > 0) {
            RateLimiter::hit($key, $decay);
        }

        if (!$server->cluster->consoleReachableFromBrowser()) {
            return view('virtpanel::admin.console-unavailable', [
                'server' => $server,
                'title' => __('virtpanel::virtpanel.console_relay_title'),
                'body' => __('virtpanel::virtpanel.console_relay_body'),
            ]);
        }

        try {
            $session = (new ConsoleService($server))->ticket();
        } catch (\Throwable $e) {
            report($e);
            abort(500, 'Could not open the console: ' . $e->getMessage());
        }

        return view('virtpanel::admin.console-popup', [
            'server' => $server,
            'wsUrl' => $session['wsUrl'],
            'password' => $session['password'],
        ]);
    }
}
