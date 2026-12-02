<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Http\Controllers;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Illuminate\Http\Request;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;

/**
 * Landing point of the e-mail link. The user must be logged in (route middleware)
 * with the very address that was invited — that is what proves they own the inbox.
 */
class InviteController
{
    public function accept(Request $request, string $token)
    {
        try {
            $share = (new ShareService)->accept($token, $request->user());
        } catch (DisplayException $e) {
            abort(403, $e->getMessage());
        }

        $service = Service::find($share->service_id);

        return redirect()->route('virtpanel.overview', $service);
    }
}
