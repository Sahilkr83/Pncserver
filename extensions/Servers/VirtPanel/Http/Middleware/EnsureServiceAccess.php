<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Http\Middleware;

use App\Models\Service;
use Closure;
use Illuminate\Http\Request;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces `can:view,service` on the client routes: owner and staff as before,
 * plus users the owner shared the service with. Which *features* a shared user
 * may open is checked again inside every page component.
 */
class EnsureServiceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $service = $request->route('service');

        if (!$service instanceof Service) {
            $service = Service::find($service);
        }

        if (!$service || ShareService::access($service, $request->user())['level'] === 'none') {
            abort(404);
        }

        return $next($request);
    }
}
