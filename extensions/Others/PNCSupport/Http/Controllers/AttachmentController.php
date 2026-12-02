<?php

namespace Paymenter\Extensions\Others\PNCSupport\Http\Controllers;

use App\Models\TicketMessageAttachment;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;
use Paymenter\Extensions\Others\PNCSupport\Services\Attachments;

class AttachmentController extends Controller
{
    /**
     * Authorised download. Uses the native TicketMessageAttachment policy
     * (owner of the ticket, or staff with ticket permission). 404 on denial
     * so attachment ids cannot be probed.
     */
    public function show(Request $request, string $uuid)
    {
        $attachment = TicketMessageAttachment::where('uuid', $uuid)->first();
        $user = $request->user();

        abort_unless($attachment && $user, 404);

        // Owner or native staff (native policy), or PNC staff who may see this ticket's department.
        $allowed = $user->can('view', $attachment);
        if (!$allowed) {
            $meta = TicketMeta::where('ticket_id', $attachment->ticketMessage?->ticket_id)->first();
            $allowed = $meta && Access::canSee($user, $meta);
        }
        abort_unless($allowed, 404);

        $path = realpath($attachment->local_path);
        $root = realpath(storage_path('app/tickets/uploads'));

        abort_unless($path && $root && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path), 404);

        $name = Attachments::safeName((string) $attachment->filename);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        // Only raster images may be shown inline; everything else is a download.
        if ($request->boolean('inline') && Attachments::isRasterImage($name) && str_starts_with((string) $attachment->mime_type, 'image/')) {
            return response()->file($path, $headers + ['Content-Type' => $attachment->mime_type]);
        }

        return response()->download($path, $name, $headers + ['Content-Type' => 'application/octet-stream']);
    }
}
