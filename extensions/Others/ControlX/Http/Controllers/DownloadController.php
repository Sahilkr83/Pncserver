<?php

namespace Paymenter\Extensions\Others\ControlX\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Services\InstallerService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Public downloads: the installer script, the agent archive and the bundled Chart.js. */
class DownloadController extends Controller
{
    public function installer(InstallerService $installer): Response
    {
        try {
            $body = $installer->renderInstaller();
        } catch (\Throwable $e) {
            report($e);
            abort(503, 'ControlX is not configured.');
        }

        return response($body, 200, [
            'Content-Type' => 'text/x-shellscript; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function agent(string $version, InstallerService $installer): BinaryFileResponse
    {
        abort_unless($version === $installer->version(), 404);
        $path = $installer->archivePath();
        abort_unless(is_file($path), 404);

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/gzip',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Chart.js is shipped inside the extension, so the admin pages need no CDN. */
    public function chartJs(): Response
    {
        abort_unless(Auth::check(), 403);
        $file = dirname(__DIR__, 2) . '/resources/assets/chart.umd.js';
        abort_unless(is_file($file), 404);

        return response(file_get_contents($file), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
