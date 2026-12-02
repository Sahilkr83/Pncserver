<?php

namespace Paymenter\Extensions\Servers\HostPanel\Http;

use App\Models\Service;
use Illuminate\Routing\Controller;
use Paymenter\Extensions\Servers\HostPanel\HostPanel;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentClient;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentException;

class DownloadController extends Controller
{
    public function backup(Service $service, string $name)
    {
        $type = str_ends_with($name, '.enc') ? 'application/octet-stream' : 'application/gzip';

        return $this->send($service, '/v1/backups/download', ['name' => $name], $name, $type);
    }

    public function database(Service $service, string $name)
    {
        return $this->send($service, '/v1/db/export', ['name' => $name], $name . '.sql.gz', 'application/gzip');
    }

    public function log(Service $service, string $source, string $name)
    {
        return $this->send($service, '/v1/logs/download', ['source' => $source, 'name' => $name], $name, 'text/plain; charset=utf-8');
    }

    public function hook(int $service, string $repo, string $token)
    {
        $svc = Service::with('product.server', 'properties')->find($service);
        // Same answer for every failure so the URL cannot be probed.
        if (!$svc || $svc->status !== Service::STATUS_ACTIVE || $svc->product?->server?->extension !== 'HostPanel') {
            return response()->json(['ok' => false], 404);
        }
        $user = HostPanel::accountFor($svc);
        if ($user === null) {
            return response()->json(['ok' => false], 404);
        }

        try {
            $result = AgentClient::forService($svc)->call('/v1/git/hook', ['user' => $user, 'id' => $repo, 'token' => $token], 1500);
        } catch (AgentException $e) {
            return response()->json(['ok' => false], in_array($e->status, [403, 404, 429], true) ? $e->status : 502);
        }

        return response()->json(['ok' => (bool) ($result['ok'] ?? false)]);
    }

    private function send(Service $service, string $path, array $payload, string $filename, string $type)
    {
        // Only the owner of an active HostPanel service; the account name comes
        // from the service, never from the request.
        abort_unless(
            $service->user_id === auth()->id()
                && $service->status === Service::STATUS_ACTIVE
                && $service->product?->server?->extension === 'HostPanel',
            404,
        );

        $user = HostPanel::accountFor($service);
        abort_unless($user !== null, 404);

        try {
            [$stream, $length] = AgentClient::forService($service)->stream($path, ['user' => $user] + $payload);
        } catch (AgentException $e) {
            abort(404, $e->getMessage());
        }

        $headers = ['Content-Type' => $type, 'Cache-Control' => 'no-store'];
        if ($length !== null) {
            $headers['Content-Length'] = (string) $length;
        }

        return response()->streamDownload(function () use ($stream) {
            while (!$stream->eof()) {
                echo $stream->read(1024 * 256);
                flush();
            }
        }, $filename, $headers);
    }
}
