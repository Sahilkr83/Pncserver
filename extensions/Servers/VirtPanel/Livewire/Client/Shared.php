<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Livewire\Component as BaseComponent;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProxmoxApiClient;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
use Throwable;

/**
 * "Shared servers": the VPS other customers gave the logged-in user access to, with live
 * status, CPU / memory, what the user may do and a link into the full server page. Also
 * lists waiting invitations. One Proxmox call per cluster (cached 15 s) feeds all cards.
 */
class Shared extends BaseComponent
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * Accept a waiting invitation (verified e-mail accounts only) and open the server.
     */
    public function accept(int $shareId)
    {
        $share = (new ShareService)->acceptPending($shareId, auth()->user());

        $service = Service::find($share->service_id);

        if (!$service) {
            throw new DisplayException(__('virtpanel::manage.share_invite_invalid'));
        }

        return $this->redirectRoute('virtpanel.overview', ['service' => $service->id], navigate: true);
    }

    /**
     * Status + usage of every VM of a cluster in one call.
     *
     * @return array<int, array{status: string, cpu: float, mem: float, maxmem: float}>
     */
    private function liveVms(Cluster $cluster): array
    {
        return Cache::remember('virtpanel_dash_vms_' . $cluster->id, 15, function () use ($cluster) {
            try {
                $rows = (new ProxmoxApiClient($cluster))->get('/cluster/resources', [], null, true) ?? [];
            } catch (Throwable $e) {
                report($e);

                return [];
            }

            return collect($rows)
                ->filter(fn ($row) => ($row['type'] ?? '') === 'qemu' && isset($row['vmid']))
                ->mapWithKeys(fn ($row) => [(int) $row['vmid'] => [
                    'status' => (string) ($row['status'] ?? 'unknown'),
                    'cpu' => (float) ($row['cpu'] ?? 0),
                    'mem' => (float) ($row['mem'] ?? 0),
                    'maxmem' => (float) ($row['maxmem'] ?? 0),
                ]])
                ->all();
        });
    }

    /**
     * One display row per shared server: [server, kind, owner name, permission keys].
     *
     * @return Collection<int, array{0: Server, 1: string, 2: ?string, 3: array<int, string>}>
     */
    private function servers(User $user): Collection
    {
        $with = ['service.product.settings', 'template', 'cluster'];

        return ShareService::sharedWith($user)
            ->filter(fn ($share) => $share->server)
            ->map(function ($share) use ($with) {
                $share->server->loadMissing($with);

                return [$share->server, 'shared', $share->owner?->name ?: $share->owner?->email, ShareService::clean((array) $share->permissions)];
            })
            ->values();
    }

    /**
     * @param  array{0: Server, 1: string, 2: ?string, 3: array<int, string>}  $row
     */
    private function entry(array $row, array $live): array
    {
        [$server, $kind, $owner, $permissions] = $row;

        $vm = $live[(int) $server->vmid] ?? null;

        $state = match (true) {
            $server->isUnderDdosHold() => 'paused',
            $server->status === 'suspended' => 'suspended',
            $server->status === 'installing' => 'installing',
            $vm !== null => in_array($vm['status'], ['running', 'stopped'], true) ? $vm['status'] : 'unknown',
            default => 'unknown',
        };

        $running = $state === 'running' && $vm !== null;

        $traffic = null;
        if (in_array('traffic', $permissions, true)) {
            $service = new TrafficService;
            $limitGb = $service->limitGb($server, $server->effectiveSettings());
            $used = $service->used($server);

            $traffic = [
                'used' => $used,
                'limit_gb' => $limitGb,
                'percent' => $limitGb > 0 ? min(100, round($used / ($limitGb * TrafficService::GIB) * 100)) : null,
            ];
        }

        return [
            'id' => $server->id,
            'kind' => $kind,
            'owner' => $owner,
            'permissions' => $permissions,
            'hostname' => (string) $server->hostname,
            'ip' => $server->primaryIpv4() ?? $server->primaryIpv6(),
            'os' => $server->template?->name,
            'state' => $state,
            'cpu' => $running ? min(100, round($vm['cpu'] * 100)) : null,
            'mem' => $running && $vm['maxmem'] > 0 ? min(100, round($vm['mem'] / $vm['maxmem'] * 100)) : null,
            'traffic' => $traffic,
            'url' => route('virtpanel.overview', ['service' => $server->service_id]),
        ];
    }

    public function render()
    {
        $user = auth()->user();
        $rows = $this->servers($user);

        $live = [];
        foreach ($rows->map(fn ($row) => $row[0]->cluster)->filter()->unique('id') as $cluster) {
            $live[$cluster->id] = $this->liveVms($cluster);
        }

        $entries = $rows
            ->map(fn ($row) => $this->entry($row, $live[$row[0]->cluster_id] ?? []))
            ->sortBy('hostname')
            ->values();

        $needle = mb_strtolower(trim($this->search));

        $visible = $entries
            ->when($needle !== '', fn ($c) => $c->filter(fn ($e) => str_contains(mb_strtolower(implode(' ', [$e['hostname'], $e['ip'], $e['os'], $e['owner']])), $needle)))
            ->values();

        return view('virtpanel::client.shared', [
            'entries' => $visible,
            'total' => $entries->count(),
            'pending' => ShareService::pendingFor($user),
            'verified' => ShareService::emailVerified($user),
            'permissionMeta' => ShareService::PERMISSIONS,
            'human' => fn ($bytes) => TrafficService::human($bytes),
        ])->layoutData([
            'sidebar' => true,
            'title' => __('virtpanel::virtpanel.shared_title'),
        ]);
    }
}
