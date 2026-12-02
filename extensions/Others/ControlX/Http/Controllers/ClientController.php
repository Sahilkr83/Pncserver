<?php

namespace Paymenter\Extensions\Others\ControlX\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsAccess;
use Paymenter\Extensions\Others\ControlX\Models\VpsCommand;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Services\CommandService;
use Paymenter\Extensions\Others\ControlX\Services\InstallerService;
use Paymenter\Extensions\Others\ControlX\Services\PairingService;
use Paymenter\Extensions\Others\ControlX\Support\Format;

/** Customer-facing pages: a logged-in user sees only the VPS an administrator gave them access to. */
class ClientController extends Controller
{
    public function index()
    {
        $grants = VpsAccess::with('vps')->where('user_id', Auth::id())->get()->filter(fn ($a) => $a->vps)->values();

        $rx = 0.0;
        $tx = 0.0;
        $offline = [];
        foreach ($grants as $g) {
            $l = $g->vps->latest ?? [];
            $rx += (float) ($l['rx_bytes'] ?? 0);
            $tx += (float) ($l['tx_bytes'] ?? 0);
            if ($g->vps->connectionState() === 'offline') {
                $offline[] = $g->vps->name;
            }
        }

        return view('controlx::client.index', [
            'user' => Auth::user(),
            'grants' => $grants,
            'rx' => $rx,
            'tx' => $tx,
            'offline' => $offline,
        ]);
    }

    public function show(int $vps)
    {
        [$row, $access] = $this->resolve($vps);

        return view('controlx::client.show', [
            'vps' => $row,
            'access' => $access,
            'multiple' => VpsAccess::where('user_id', Auth::id())->count() > 1,
        ]);
    }

    public function state(int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        app(CommandService::class)->expireStale($row->id);

        $l = $row->latest ?? [];
        $state = $row->connectionState();
        $last = VpsCommand::where('vps_id', $row->id)->where('requested_by', Auth::id())->orderByDesc('id')->first();

        return response()->json([
            'name' => $row->name,
            'ip' => $row->ip_address,
            'state' => $state,
            'label' => $row->stateLabel(),
            'status' => $row->status,
            'os' => $row->os,
            'arch' => $row->arch,
            'disk_type' => $row->disk_type,
            'cores' => $l['cpu_cores'] ?? null,
            'cpu' => isset($l['cpu_percent']) ? round((float) $l['cpu_percent'], 1) : null,
            'ram' => Format::percent($l['ram_used'] ?? null, $l['ram_total'] ?? null),
            'disk' => Format::percent($l['disk_used'] ?? null, $l['disk_total'] ?? null),
            'ram_used' => $l['ram_used'] ?? null,
            'ram_total' => $l['ram_total'] ?? null,
            'disk_used' => $l['disk_used'] ?? null,
            'disk_total' => $l['disk_total'] ?? null,
            'rx_bytes' => $l['rx_bytes'] ?? null,
            'tx_bytes' => $l['tx_bytes'] ?? null,
            'rx_bps' => $l['rx_bps'] ?? null,
            'tx_bps' => $l['tx_bps'] ?? null,
            'uptime' => ($state === 'online' && isset($l['uptime']) && $row->last_heartbeat_at)
                ? (int) $l['uptime'] + max(0, time() - $row->last_heartbeat_at->getTimestamp()) : null,
            'perms' => [
                'restart' => (bool) $access->can_restart, 'password' => (bool) $access->can_password,
                'rename' => (bool) $access->can_rename, 'disconnect' => (bool) $access->can_disconnect, 'connect' => (bool) $access->can_connect,
            ],
            'command' => $last ? [
                'type' => $last->typeLabel(),
                'status' => $last->status,
                'label' => $last->statusLabel(),
                'result' => $last->result,
                'active' => $last->isActive(),
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function restart(Request $request, int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        abort_unless($access->can_restart, 403);

        try {
            app(CommandService::class)->requestReboot($row, Auth::user(), $request->ip());
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function password(Request $request, int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        abort_unless($access->can_password, 403);

        $data = $request->validate([
            'username' => ['required', 'string', 'regex:/^[a-z_][a-z0-9_-]{0,31}$/'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'same:password_confirmation'],
            'password_confirmation' => ['required', 'string'],
        ]);

        try {
            app(CommandService::class)->requestPassword($row, Auth::user(), $data['username'], $data['password'], $request->ip());
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function rename(Request $request, int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        abort_unless($access->can_rename, 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $old = $row->name;
        $row->update(['name' => trim($data['name'])]);
        AuditLog::record('vps_renamed', $row, ['from' => $old, 'to' => $row->name]);

        return response()->json(['ok' => true]);
    }

    public function disconnect(Request $request, int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        abort_unless($access->can_disconnect, 403);
        if ($row->status !== MonitoredVps::STATUS_ACTIVE) {
            return response()->json(['error' => 'This server is not connected.'], 422);
        }

        app(PairingService::class)->revoke($row, Auth::user());

        return response()->json(['ok' => true]);
    }

    /** New one-time install command for a server that is not connected (yet / any more). */
    public function connect(Request $request, int $vps): JsonResponse
    {
        [$row, $access] = $this->resolve($vps);
        abort_unless($access->can_connect, 403);
        if ($row->status === MonitoredVps::STATUS_ACTIVE) {
            return response()->json(['error' => 'This server is already connected.'], 422);
        }

        try {
            $token = app(PairingService::class)->issue($row, Auth::user());
            $command = app(InstallerService::class)->installCommand($token);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'Could not create the install command. Please contact support.'], 500);
        }

        return response()->json([
            'command' => $command,
            'expires_at' => $row->pairing_expires_at?->timezone(config('app.timezone'))->format('d M Y H:i'),
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array{0: MonitoredVps, 1: VpsAccess} 404 for everything the user has no grant for (no hint that it exists) */
    private function resolve(int $vps): array
    {
        $access = VpsAccess::forUser(Auth::id(), $vps);
        abort_unless($access, 404);
        $row = MonitoredVps::find($vps);
        abort_unless($row, 404);

        return [$row, $access];
    }
}
