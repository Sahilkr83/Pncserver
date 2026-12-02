@php
    /** @var \Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress $ip */
    $ip = $getRecord();
    $id = (int) $ip->id;
    $mono = 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;';
    $free = $ip->assigned_server_id === null;
    $status = $ip->assigned_server_id ? 'Used' : ($ip->reserved ? 'Reserved' : 'Free');
    $statusColor = match ($status) {
        'Used' => 'danger',
        'Reserved' => 'warning',
        default => 'success',
    };
    $differs = $ip->macDiffers();
    $problems = \Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::forIp($ip);
    $hasError = collect($problems)->contains(fn ($p) => $p['severity'] === 'error');
    $problemCodes = collect($problems)->pluck('code')->all();
@endphp

{{--
    Closed: the IP and a Details button. Click the IP (or the MAC in the details): it is copied.
    Click the arrow on the right: the details and buttons open inside the same box.
--}}
<div
    x-data="{
        open: false,
        copied: null,
        copy(text, key) {
            if (! text) return;
            const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1500) };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done).catch(() => this.fallback(text, done));
            } else {
                this.fallback(text, done);
            }
        },
        fallback(text, done) {
            const el = document.createElement('textarea');
            el.value = text;
            el.setAttribute('readonly', '');
            el.style.position = 'fixed';
            el.style.opacity = '0';
            document.body.appendChild(el);
            el.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(el);
        },
    }"
    x-on:click.stop
    class="vp-ipbox"
    style="min-width:0;width:100%;box-sizing:border-box;padding:.5rem .75rem;{{ $problems ? ($hasError ? 'border-color:rgba(239,68,68,.45);' : 'border-color:rgba(245,158,11,.5);') : '' }}"
>
    <style>
        .vp-ipstatus { display: inline-flex; }
        /* action buttons: stretch across the box on phones, natural size on desktop */
        .vp-ipactions > * { flex: 1 1 auto; justify-content: center; }
        @media (min-width: 768px) {
            .vp-ipactions > * { flex: 0 0 auto; }
            .vp-ipbox { padding: .5rem 1rem !important; }
        }
        /* soft outlines: light in light mode, barely-there in dark mode */
        .vp-ipbox { border: 1px solid rgba(15, 23, 42, .09); border-radius: .75rem; background: rgba(15, 23, 42, .015); transition: border-color .15s; }
        .vp-ipbox:hover { border-color: rgba(15, 23, 42, .16); }
        .vp-ipbtn { border: 1px solid rgba(15, 23, 42, .12); background: transparent; }
        .vp-ipbtn:hover { background: rgba(15, 23, 42, .04); }
        .vp-ipdiv { border-top: 1px solid rgba(15, 23, 42, .08); }
        .dark .vp-ipbox { border-color: rgba(255, 255, 255, .07); background: rgba(255, 255, 255, .02); }
        .dark .vp-ipbox:hover { border-color: rgba(255, 255, 255, .12); }
        .dark .vp-ipbtn { border-color: rgba(255, 255, 255, .10); }
        .dark .vp-ipbtn:hover { background: rgba(255, 255, 255, .05); }
        .dark .vp-ipdiv { border-top-color: rgba(255, 255, 255, .06); }
    </style>
    {{-- Header: IP (click = copy) + status on the left, arrow (show / hide details) on the right --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;">
        <div style="display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;min-width:0;">
            <button
                type="button"
                x-on:click="copy('{{ $ip->address }}', 'ip')"
                title="Click to copy IP"
                class="text-gray-950 dark:text-white"
                style="display:inline-flex;align-items:center;gap:.375rem;background:none;border:0;padding:0;cursor:pointer;text-align:left;{{ $mono }}font-weight:600;"
            >
                <span>{{ $ip->address }}</span>
                <span x-show="copied !== 'ip'">
                    <x-filament::icon icon="heroicon-m-clipboard-document" class="size-4 text-gray-400" />
                </span>
                <span x-show="copied === 'ip'" x-cloak class="text-success-600 dark:text-success-400" style="display:inline-flex;align-items:center;gap:.25rem;font-size:.75rem;font-weight:500;">
                    <x-filament::icon icon="heroicon-m-check" class="size-4" /> Copied
                </span>
            </button>

            <span class="vp-ipstatus"><x-filament::badge :color="$statusColor" size="sm">{{ $status }}</x-filament::badge></span>

            @if ($problems)
                <button type="button" x-on:click="open = true" title="{{ collect($problems)->pluck('title')->implode(', ') }}" style="background:none;border:0;padding:0;cursor:pointer;display:inline-flex;">
                    <x-filament::badge :color="$hasError ? 'danger' : 'warning'" size="sm" icon="heroicon-m-exclamation-triangle">
                        {{ count($problems) === 1 ? $problems[0]['title'] : count($problems) . ' problems' }}
                    </x-filament::badge>
                </button>
            @endif
        </div>

        <button
            type="button"
            x-on:click="open = ! open"
            class="vp-ipbtn text-gray-600 dark:text-gray-300"
            style="flex:none;display:inline-flex;align-items:center;justify-content:center;width:2rem;height:2rem;background:none;border:0;border-radius:.5rem;padding:0;cursor:pointer;"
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

    {{-- Details: a card like the server cards (2-column label / value grid, divider, buttons) --}}
    @php
        $sameVm = $ip->server && $ip->detected_vm && $ip->server->hostname === $ip->detected_vm;
        $showFound = $ip->detected_vm && ! $sameVm;
        $showVmMac = $ip->detected_mac && ($differs || ! $ip->mac);
        $note = $ip->note;
        if ($note && $ip->detected_vm && str_starts_with($note, 'Found on')) {
            $note = null;
        }
        $label = 'text-gray-500 dark:text-gray-400';
        $labelStyle = 'font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;line-height:1.2;';
        $value = 'text-sm text-gray-950 dark:text-white';
        $valueStyle = 'margin-top:.25rem;overflow-wrap:anywhere;';
    @endphp
    <div x-show="open" x-cloak x-transition.opacity style="margin-top:.5rem;width:100%;">
        <div class="vp-ipdiv" style="padding-top:.75rem;width:100%;box-sizing:border-box;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr));gap:.5rem 2rem;">

                @php
                    $row = 'display:grid;grid-template-columns:5.5rem minmax(0,1fr);gap:.5rem;align-items:baseline;';
                @endphp

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Status</div>
                    <div><x-filament::badge :color="$statusColor">{{ $status }}</x-filament::badge></div>
                </div>

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Pool</div>
                    <div class="{{ $value }}" style="overflow-wrap:anywhere;">{{ $ip->pool?->name ?? 'Not in pool' }}</div>
                </div>

                @if ($ip->series)
                    <div style="{{ $row }}">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">Series</div>
                        <div class="{{ $value }}" style="overflow-wrap:anywhere;{{ $mono }}">{{ $ip->series }}</div>
                    </div>
                @endif

                @if ($ip->gateway)
                    <div style="{{ $row }}">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">Gateway</div>
                        <div class="{{ $value }}" style="overflow-wrap:anywhere;{{ $mono }}">{{ $ip->gateway }}</div>
                    </div>
                @endif

                @if ($ip->server)
                    <div style="{{ $row }}">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">Used by</div>
                        <div class="{{ $value }}" style="overflow-wrap:anywhere;">
                            {{ $ip->server->hostname }}
                            @if ($ip->server->status === 'orphan')<span class="text-gray-500 dark:text-gray-400">(orphan)</span>@endif
                            @if ($sameVm)
                                <div class="text-xs text-gray-500 dark:text-gray-400">VMID {{ $ip->detected_vmid }}@if ($ip->detectedCluster) · {{ $ip->detectedCluster->name }}@endif</div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($showFound)
                    <div style="{{ $row }}">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">Found on</div>
                        <div class="{{ $value }}" style="overflow-wrap:anywhere;">
                            {{ $ip->detected_vm }}
                            <div class="text-xs text-gray-500 dark:text-gray-400">VMID {{ $ip->detected_vmid }}@if ($ip->detectedCluster) · {{ $ip->detectedCluster->name }}@endif</div>
                        </div>
                    </div>
                @endif

                <div style="{{ $row }}">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">MAC</div>
                    <div>
                        @if ($ip->mac)
                            <button
                                type="button"
                                x-on:click="copy('{{ $ip->mac }}', 'mac')"
                                title="Click to copy MAC"
                                class="{{ $value }}"
                                style="display:inline-flex;align-items:center;gap:.375rem;background:none;border:0;padding:0;cursor:pointer;text-align:left;{{ $mono }}"
                            >
                                <span>{{ $ip->mac }}</span>
                                <span x-show="copied !== 'mac'"><x-filament::icon icon="heroicon-m-clipboard-document" class="size-4 text-gray-400" /></span>
                                <span x-show="copied === 'mac'" x-cloak class="text-success-600 dark:text-success-400"><x-filament::icon icon="heroicon-m-check" class="size-4" /></span>
                            </button>
                        @else
                            <span class="text-sm text-gray-400">No MAC yet</span>
                        @endif
                    </div>
                </div>

                @if ($showVmMac)
                    <div style="{{ $row }}">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">MAC on VM</div>
                        <div>
                            <button
                                type="button"
                                x-on:click="copy('{{ $ip->detected_mac }}', 'vmmac')"
                                title="Click to copy MAC"
                                class="text-sm {{ $differs ? 'text-danger-600 dark:text-danger-400' : 'text-gray-950 dark:text-white' }}"
                                style="display:inline-flex;align-items:center;gap:.375rem;background:none;border:0;padding:0;cursor:pointer;text-align:left;{{ $mono }}"
                            >
                                <span>{{ $ip->detected_mac }}</span>
                                <span x-show="copied !== 'vmmac'"><x-filament::icon icon="heroicon-m-clipboard-document" class="size-4 text-gray-400" /></span>
                                <span x-show="copied === 'vmmac'" x-cloak class="text-success-600 dark:text-success-400"><x-filament::icon icon="heroicon-m-check" class="size-4" /></span>
                            </button>
                            @if ($differs)
                                <div class="text-xs text-warning-600 dark:text-warning-400">⚠ differs from stored MAC</div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($note)
                    <div style="{{ $row }}grid-column:1 / -1;">
                        <div class="{{ $label }}" style="{{ $labelStyle }}">Note</div>
                        <div class="{{ $value }}" style="overflow-wrap:anywhere;">{{ $note }}</div>
                    </div>
                @endif
            </div>

            @if ($problems)
                <div style="margin-top:.75rem;padding:.625rem .75rem;border-radius:.75rem;border:1px solid {{ $hasError ? 'rgba(239,68,68,.35)' : 'rgba(245,158,11,.4)' }};background:{{ $hasError ? 'rgba(239,68,68,.06)' : 'rgba(245,158,11,.07)' }};">
                    <div class="{{ $hasError ? 'text-danger-600 dark:text-danger-400' : 'text-warning-600 dark:text-warning-400' }}" style="display:flex;align-items:center;gap:.375rem;font-size:.8125rem;font-weight:600;">
                        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4" /> {{ count($problems) === 1 ? '1 problem' : count($problems) . ' problems' }} with this IP
                    </div>
                    @foreach ($problems as $problem)
                        <div style="margin-top:.5rem;">
                            <div class="text-gray-950 dark:text-white" style="font-size:.8125rem;font-weight:600;">
                                {{ $problem['title'] }}
                                <span class="text-xs {{ $problem['severity'] === 'error' ? 'text-danger-600 dark:text-danger-400' : 'text-warning-600 dark:text-warning-400' }}" style="font-weight:500;">· {{ $problem['severity'] === 'error' ? 'error' : 'warning' }}</span>
                            </div>
                            <div class="text-xs text-gray-600 dark:text-gray-300" style="overflow-wrap:anywhere;">{{ $problem['text'] }}</div>
                        </div>
                    @endforeach
                    <div class="vp-ipactions" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.625rem;">
                        @if (in_array('mac_mismatch', $problemCodes, true))
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('useVmMac', { id: {{ $id }} })">Use the VM's MAC</x-filament::button>
                        @endif
                        @if (in_array('stale_assignment', $problemCodes, true))
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('releaseStale', { id: {{ $id }} })">Release IP</x-filament::button>
                        @endif
                        @if (in_array('free_but_in_use', $problemCodes, true))
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('reserveIp', { id: {{ $id }} })">Reserve IP</x-filament::button>
                        @endif
                        @if (in_array('duplicate_mac', $problemCodes, true) && $free)
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('ipMac', { id: {{ $id }} })">New MAC</x-filament::button>
                        @endif
                        @if (array_intersect(['outside_subnet', 'network_address', 'gateway_ip'], $problemCodes) && $free && $ip->ip_pool_id)
                            <x-filament::button size="sm" color="warning" wire:click="mountAction('removeIpFromPool', { id: {{ $id }} })">Take out of pool</x-filament::button>
                        @endif
                        <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('scanIp', { id: {{ $id }} })">Scan again</x-filament::button>
                    </div>
                </div>
            @endif

            {{-- Buttons: fill the card width --}}
            <div class="vp-ipdiv vp-ipactions" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.75rem;padding-top:.75rem;">
                <x-filament::button size="sm" color="info" outlined wire:click="mountAction('scanIp', { id: {{ $id }} })">Scan</x-filament::button>
                <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('editIp', { id: {{ $id }} })">Edit</x-filament::button>
                <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('moveIpToPool', { id: {{ $id }} })">Move to pool</x-filament::button>
                @if ($ip->ip_pool_id && $free)
                    <x-filament::button size="sm" color="warning" outlined wire:click="mountAction('removeIpFromPool', { id: {{ $id }} })">Out of pool</x-filament::button>
                @endif
                @if (empty($ip->mac) || $free)
                    <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('ipMac', { id: {{ $id }} })">{{ $ip->mac ? 'New MAC' : 'Generate MAC' }}</x-filament::button>
                @endif
                <x-filament::button size="sm" color="danger" wire:click="mountAction('deleteIp', { id: {{ $id }} })" title="Removes the IP from the panel only. Nothing changes on Proxmox.">Remove</x-filament::button>
            </div>
        </div>
    </div>
</div>
