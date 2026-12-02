<?php

namespace Paymenter\Extensions\Others\KYC\Http\Controllers;

use Illuminate\Routing\Controller;
use Paymenter\Extensions\Others\KYC\Models\Document;
use Paymenter\Extensions\Others\KYC\Services\KycService;

class DocumentController extends Controller
{
    public function show($document)
    {
        $user = auth()->user();
        $doc = Document::findOrFail($document);

        // Only the owner or staff with permission
        $isOwner = $doc->user_id === $user->id;
        $isStaff = KycService::staffCan($user, 'admin.kyc.view');
        abort_unless($isOwner || $isStaff, 403);

        try {
            $data = KycService::readDocument($doc);
        } catch (\Throwable) {
            abort(404);
        }
        KycService::audit('view', $doc->user_id, $user->id, $doc->id, ['by' => $isStaff ? 'staff' : 'owner']);

        return response($data, 200, [
            'Content-Type' => $doc->mime,
            'Content-Disposition' => 'inline; filename="kyc-' . $doc->id . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
        ]);
    }
}
