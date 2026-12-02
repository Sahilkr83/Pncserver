@php
    /** @var \Paymenter\Extensions\Servers\VirtPanel\Models\Server $server */
    $server = $getRecord();
    $id = (int) $server->id;
    $mono = 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;';

    $statusColor = match ($server->status) {
        'active' => 'success',
        'suspended' => 'warning',
        'orphan' => 'danger',
        'admin' => 'info',
        default => 'gray',
    };

    $live = \Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource::liveStatusOf($server);
    $liveColor = match ($live) {
        'running' => 'success',
        'stopped' => 'gray',
        default => 'danger',
    };

    $isOrphan = $server->service_id === null && ! $server->isAdmin() && $server->isOrphan();
    $ips = collect($server->ips ?? [])->pluck('address')->filter()->values();
    $cluster = $server->cluster;
    $canConsole = $cluster && $cluster->console_enabled && $cluster->feature('console');

    // Expiry date of the customer's service (orphan / admin VMs have none).
    $expiresAt = $server->service_id && $server->service?->expires_at ? \Illuminate\Support\Carbon::parse($server->service->expires_at) : null;
    $expired = $expiresAt && $expiresAt->isPast();
    $daysLeft = $expiresAt ? (int) abs($expiresAt->copy()->startOfDay()->diffInDays(now()->startOfDay())) : null;

    $label = 'text-gray-500 dark:text-gray-400';
    $labelStyle = 'font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;line-height:1.2;';
    $value = 'text-sm text-gray-950 dark:text-white';
    $row = 'display:grid;grid-template-columns:5.5rem minmax(0,1fr);gap:.5rem;align-items:baseline;';
@endphp

{{--
    Closed: hostname, VMID and status. Click the arrow on the right: the other details and the buttons
    open inside the same box.
--}}
<div
    x-data="{ open: false }"
    x-on:click.stop
    class="vp-srvbox"
    style="min-width:0;width:100%;box-sizing:border-box;padding:.75rem .75rem .75rem 1.25rem;margin:.5rem 0;"
>
    <style>
        .vp-srvactions > * { flex: 1 1 auto; justify-content: center; }
        @media (min-width: 768px) {
            .vp-srvactions > * { flex: 0 0 auto; }
            .vp-srvbox { padding: .875rem 1.25rem !important; }
        }
        .vp-srvbox { border: 1px solid rgba(15, 23, 42, .10); border-radius: .875rem; background: rgba(15, 23, 42, .02); transition: border-color .15s, background-color .15s; }
        .vp-srvhead { display: grid; align-items: center; grid-template-columns: minmax(0, 1fr) 2.75rem 4.75rem 2rem; column-gap: .5rem; }
        .vp-srvhead > span:not(.vp-srvname) { display: flex; align-items: center; }
        @media (min-width: 768px) {
            .vp-srvhead { grid-template-columns: minmax(0, 1fr) 6rem 8rem 2.25rem; column-gap: 1.5rem; }
        }
        .vp-srvname { font-size: .9375rem; font-weight: 600; letter-spacing: .005em; }
        .vp-srvbtn { transition: background-color .15s; }
        .vp-srvbox:hover { border-color: rgba(15, 23, 42, .16); }
        .vp-srvbtn:hover { background: rgba(15, 23, 42, .05); }
        .vp-srvdiv { border-top: 1px solid rgba(15, 23, 42, .08); }
        .dark .vp-srvbox { border-color: rgba(255, 255, 255, .07); background: rgba(255, 255, 255, .02); }
        .dark .vp-srvbox:hover { border-color: rgba(255, 255, 255, .12); }
        .dark .vp-srvbtn:hover { background: rgba(255, 255, 255, .06); }
        .dark .vp-srvdiv { border-top-color: rgba(255, 255, 255, .06); }
    </style>

    {{-- Header: four aligned columns - hostname | VMID | status | arrow --}}
    <div class="vp-srvhead">
        <span class="vp-srvname text-gray-950 dark:text-white" title="{{ $server->hostname }}" style="display:block;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $server->hostname }}</span>
        <span><x-filament::badge color="gray" size="sm">{{ $server->vmid }}</x-filament::badge></span>
        <span><x-filament::badge :color="$statusColor" size="sm">{{ ucfirst((string) $server->status) }}</x-filament::badge></span>

        <button
            type="button"
            x-on:click="open = ! open"
            class="vp-srvbtn text-gray-600 dark:text-gray-300"
            style="justify-self:end;display:inline-flex;align-items:center;justify-content:center;width:2rem;height:2rem;background:none;border:0;border-radius:.625rem;padding:0;cursor:pointer;"
            title="Show / hide details"
            aria-label="Show / hide details"
        >
            <x-filament::icon
                icon="heroicon-m-chevron-down"
                class="size-5"
                x-bind:style="open ? 'transform: rotate(180deg)' : ''"
            />
        </button>
    </div>

    {{-- Details + buttons --}}
    <div x-show="open" x-cloak x-transition.opacity style="margin-top:.75rem;width:100%;">
        <div class="vp-srvdiv" style="padding-top:1rem;width:100%;box-sizing:border-box;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr));gap:.75rem 2rem;">

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Hostname</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;">{{ $server->hostname }}</div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Live</div>
                    <div><x-filament::badge :color="$liveColor">{{ ucfirst($live) }}</x-filament::badge></div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Service</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;">
                        @if ($server->service_id)
                            <a href="{{ \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $server->service_id]) }}" class="text-primary-600 dark:text-primary-400" style="text-decoration:none;">#{{ $server->service_id }}</a>
                            @if ($server->service?->user?->name)
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $server->service->user->name }}</div>
                            @endif
                        @else
                            {{ $server->isAdmin() ? 'Admin VM' : 'Orphan' }}
                        @endif
                    </div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Cluster</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;">{{ $cluster?->name ?? '—' }}</div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Node</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;">{{ $server->node ?: '—' }}</div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">IPs</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;{{ $mono }}">{{ $ips->isNotEmpty() ? $ips->join(', ') : '—' }}</div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Expiry</div>
                    <div class="{{ $value }}">
                        @if ($expiresAt)
                            {{ $expiresAt->format('d M Y, H:i') }}
                            @if ($expired)
                                <div class="text-xs text-danger-600 dark:text-danger-400" style="font-weight:500;">
                                    {{ $daysLeft === 0 ? 'Expired today' : 'Expired ' . $daysLeft . ' ' . \Illuminate\Support\Str::plural('day', $daysLeft) . ' ago' }}
                                </div>
                            @else
                                <div class="text-xs {{ $daysLeft <= 7 ? 'text-warning-600 dark:text-warning-400' : 'text-gray-500 dark:text-gray-400' }}">
                                    {{ $daysLeft === 0 ? 'Expires today' : 'in ' . $daysLeft . ' ' . \Illuminate\Support\Str::plural('day', $daysLeft) }}
                                </div>
                            @endif
                        @else
                            —
                        @endif
                    </div>
                </div>
            </div>

            {{-- Buttons --}}
            <div class="vp-srvdiv vp-srvactions" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem;padding-top:1rem;">
                <x-filament::button size="sm" color="gray" outlined tag="a" :href="\Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource::getUrl('view', ['record' => $server])">View</x-filament::button>

                @if ($canConsole)
                    <x-filament::button size="sm" color="gray" outlined tag="a" :href="route('virtpanel.admin.console', $server)" target="_blank">Console</x-filament::button>
                @endif

                <x-filament::button size="sm" color="primary" outlined wire:click="mountAction('serverTransfer', { id: {{ $id }} })">Transfer ownership</x-filament::button>

                @if ($isOrphan)
                    <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('serverDetectIps', { id: {{ $id }} })">Detect IPs</x-filament::button>
                    <x-filament::button size="sm" color="warning" outlined wire:click="mountAction('serverRemoveOrphan', { id: {{ $id }} })" title="Removes the VM from the panel only. Nothing changes on Proxmox.">Remove from panel</x-filament::button>
                @endif
            </div>
        </div>
    </div>
</div>
