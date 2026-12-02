<?php

namespace Paymenter\Extensions\Others\KYC\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Paymenter\Extensions\Others\KYC\Services\KycService;

class KycMiddleware
{
    /** Pages a customer may still open while KYC is mandatory (login/logout, assets, verification itself ...). */
    protected const ALWAYS_ALLOWED = [
        'kyc', 'kyc/*', 'livewire/*', 'livewire-*/*', 'logout', 'admin', 'admin/*',
        'email/*', 'verify-email/*', 'two-factor*', '2fa*', 'storage/*', 'build/*', 'assets/*', 'vendor/*',
        'extensions/*', 'favicon.ico', 'robots.txt', 'up', 'language/*', 'locale/*', 'currency/*',
    ];

    public function handle(Request $request, Closure $next)
    {
        $isPageLoad = ($request->isMethod('GET') || $request->isMethod('HEAD'))
            && !$request->expectsJson() && !$request->headers->has('X-Livewire');

        // ---- Mandatory KYC after login: every other page redirects to /kyc until it is done ----
        if ($isPageLoad && ($user = $request->user()) && KycService::mustCompleteKyc($user) && !$this->allowed($request)) {
            return redirect()->route('kyc.index');
        }

        // ---- Block mode: checkout pages ----
        if ($isPageLoad && !$request->is('livewire/*', 'kyc', 'kyc/*', 'admin', 'admin/*')) {
            $paths = array_filter(array_map('trim', explode(',', (string) KycService::cfg('blocked_paths', 'cart,cart/*,checkout,checkout/*'))));
            if ($paths && $request->is(...$paths) && KycService::shouldBlockOrder($request->user())) {
                return redirect()->route('kyc.index')->with('kyc_notice', 'purchase');
            }
        }

        return $next($request);
    }

    protected function allowed(Request $request): bool
    {
        $extra = array_filter(array_map('trim', explode(',', (string) KycService::cfg('force_allow_paths', 'invoices/*'))));

        return $request->is(...array_merge(self::ALWAYS_ALLOWED, $extra));
    }
}
