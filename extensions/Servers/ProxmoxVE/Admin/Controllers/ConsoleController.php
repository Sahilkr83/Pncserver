<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Controllers;

use App\Exceptions\DisplayException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\UserPreference;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ConsoleService;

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

        if (!$user?->hasPermission('admin.proxmoxve.view')) {
            abort(403);
        }

        $serviceUser = $server->service?->user;
        if ($serviceUser && UserPreference::blocksAdminConsole($serviceUser)) {
            abort(403, 'The customer has disabled admin console access for this server.');
        }

        if (!$server->cluster->console_enabled || !$server->cluster->feature('console')) {
            throw new DisplayException('The console is disabled for this cluster.');
        }

        $key = 'proxmoxve-admin-console:' . $user->id . ':' . $server->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw new DisplayException('Too many console attempts — please wait ' . RateLimiter::availableIn($key) . ' seconds.');
        }
        RateLimiter::hit($key, 60);

        try {
            $session = (new ConsoleService($server))->ticket();
        } catch (\Throwable $e) {
            report($e);
            abort(500, 'Could not open the console: ' . $e->getMessage());
        }

        return view('proxmoxve::admin.console-popup', [
            'server' => $server,
            'wsUrl' => $session['wsUrl'],
            'password' => $session['password'],
        ]);
    }
}
