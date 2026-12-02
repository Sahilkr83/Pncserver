@php
    $levelClass = fn ($level) => match ($level) {
        'ok' => 'vpm-ok',
        'warn' => 'vpm-warn',
        default => 'vpm-bad',
    };
    $sevClass = fn ($sev) => $sev === 'critical' ? 'vpm-bad' : ($sev === 'warning' ? 'vpm-warn' : 'vpm-ok');
    $serverUrl = fn ($id) => \Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource::getUrl('view', ['record' => $id]);
@endphp
<x-filament-panels::page>
    {{-- Scoped styles: this page must not depend on utility classes the admin build may not ship, and has to work on a phone. --}}
    <style>
        .vpm { display: flex; flex-direction: column; gap: 1.5rem; min-width: 0; }
        .vpm-cols { display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr); }
        .vpm-side { display: flex; flex-direction: column; gap: 1.5rem; min-width: 0; }
        @media (min-width: 1280px) { .vpm-cols { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); align-items: start; } }
        .vpm-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .vpm table { width: 100%; border-collapse: collapse; font-size: .875rem; min-width: 34rem; }
        .vpm th { padding: .5rem .75rem; text-align: left; font-size: .6875rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; opacity: .6; white-space: nowrap; }
        .vpm td { padding: .55rem .75rem; vertical-align: middle; border-top: 1px solid rgba(128, 128, 128, .2); }
        .vpm td.vpm-actions { text-align: right; white-space: nowrap; }
        .vpm-list { display: flex; flex-direction: column; gap: .6rem; font-size: .875rem; }
        .vpm-item { display: flex; align-items: flex-start; gap: .65rem; min-width: 0; overflow-wrap: anywhere; }
        .vpm-dot { flex-shrink: 0; width: .65rem; height: .65rem; margin-top: .4rem; border-radius: 9999px; }
        .vpm-ok { background: #22c55e; } .vpm-warn { background: #f59e0b; } .vpm-bad { background: #e5384a; }
        .vpm-muted { opacity: .7; } .vpm-faint { opacity: .5; font-size: .75rem; }
        .vpm-kv { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .15rem .75rem; padding: .3rem 0; font-size: .875rem; }
        .vpm-code { margin-top: 1rem; padding: .75rem; border-radius: .75rem; background: rgba(128, 128, 128, .12); font-size: .75rem; overflow-wrap: anywhere; }
        .vpm-btns { display: inline-flex; flex-wrap: wrap; gap: .4rem; justify-content: flex-end; }
        .vpm-low { color: #e5384a; font-weight: 600; }
        /* Phones: rows with action buttons stack instead of forcing sideways scroll on the whole page */
        @media (max-width: 640px) { .vpm td.vpm-actions { white-space: normal; } }
    </style>

    @if (!empty($error))
        <x-filament::section>
            <x-slot name="heading">The Monitoring page could not load</x-slot>
            <div class="vpm-list">
                <div class="vpm-item"><span class="vpm-dot vpm-bad"></span><div><strong>{{ $errorClass }}</strong> <span class="vpm-muted">— {{ \Illuminate\Support\Str::limit($error, 600) }}</span></div></div>
                <p class="vpm-muted">Most often the database update of this version has not been applied. On the server, from the Paymenter folder run:</p>
                <div class="vpm-code"><code>php artisan migrate --path=extensions/Servers/VirtPanel/database/migrations --force</code><br><code>php artisan optimize:clear</code></div>
                <p class="vpm-muted">Then reload this page. If it still fails, send this message together with the last lines of <code>storage/logs/laravel.log</code>.</p>
            </div>
        </x-filament::section>
    @else
    <div class="vpm">

        {{-- Health --}}
        <x-filament::section>
            <x-slot name="heading">Health</x-slot>
            <div class="vpm-list">
                @foreach ($health as $check)
                    <div class="vpm-item">
                        <span class="vpm-dot {{ $levelClass($check['level']) }}"></span>
                        <div><strong>{{ $check['label'] }}</strong> <span class="vpm-muted">— {{ $check['detail'] }}</span></div>
                    </div>
                @endforeach
            </div>
            @if ($cronUrl)
                <div class="vpm-code">
                    <strong>No Laravel scheduler? Call this URL every minute instead:</strong><br>
                    <code>* * * * * curl -fsS "{{ $cronUrl }}" &gt;/dev/null</code>
                </div>
            @endif
        </x-filament::section>

        {{-- Active DDoS holds --}}
        <x-filament::section>
            <x-slot name="heading">Servers held by DDoS auto-protect</x-slot>
            @if ($holds->isEmpty())
                <p class="vpm-muted">None right now.</p>
            @else
                <div class="vpm-scroll">
                    <table>
                        <thead><tr><th>Server</th><th>Customer</th><th>State</th><th>Attacks</th><th>Back online</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($holds as $server)
                            <tr>
                                <td><a class="fi-link fi-color-primary" href="{{ $serverUrl($server->id) }}">{{ $server->hostname }}</a></td>
                                <td>{{ $server->service?->user?->name ?? '—' }}</td>
                                <td>{{ $server->ddos_state === 'review' ? 'Needs review' : 'Paused' }}</td>
                                <td>{{ $server->ddos_strikes }}</td>
                                <td>{{ $server->ddos_until?->diffForHumans() ?? 'manual release' }}</td>
                                <td class="vpm-actions">
                                    @if ($canUpdate)
                                        <x-filament::button size="xs" wire:click="releaseHold({{ $server->id }})" wire:confirm="Release this server now? The VM comes back online immediately.">Release now</x-filament::button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Traffic --}}
        <div class="vpm-cols">
            <x-filament::section>
                <x-slot name="heading">Top traffic users this cycle</x-slot>
                <x-slot name="description">Counting: {{ $mode === 'both' ? 'incoming + outgoing' : ($mode === 'in' ? 'incoming' : 'outgoing') }} traffic.</x-slot>
                @if ($top->isEmpty())
                    <p class="vpm-muted">No measurements yet.</p>
                @else
                    <div class="vpm-scroll">
                        <table>
                            <thead><tr><th>Server</th><th>Customer</th><th>Used</th><th>Limit</th><th>State</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($top as $row)
                                <tr>
                                    <td><a class="fi-link fi-color-primary" href="{{ $row['url'] }}">{{ $row['server']->hostname }}</a></td>
                                    <td>{{ $row['server']->service?->user?->name ?? '—' }}</td>
                                    <td>{{ $human($row['used']) }}@if ($row['percent'] !== null) <span class="vpm-muted">({{ $row['percent'] }}%)</span>@endif</td>
                                    <td>{{ $row['limitGb'] > 0 ? $row['limitGb'] . ' GB' : 'unlimited' }}</td>
                                    <td>{{ ucfirst($row['state']) }}</td>
                                    <td class="vpm-actions">
                                        @if ($canUpdate)
                                            <span class="vpm-btns">
                                                <x-filament::button size="xs" color="gray" wire:click="resetTraffic({{ $row['server']->id }})" wire:confirm="Reset this server's traffic counters and lift any restriction?">Reset</x-filament::button>
                                                <x-filament::button size="xs" color="gray" wire:click="toggleWhitelist({{ $row['server']->id }})">{{ $row['server']->ddos_whitelisted ? 'Remove DDoS exclusion' : 'Exclude from DDoS' }}</x-filament::button>
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>

            <div class="vpm-side">
                <x-filament::section>
                    <x-slot name="heading">Over the limit</x-slot>
                    @if ($overLimit->isEmpty())
                        <p class="vpm-muted">Nobody is over their allowance.</p>
                    @else
                        @foreach ($overLimit as $row)
                            <div class="vpm-kv">
                                <a class="fi-link fi-color-primary" href="{{ $row['url'] }}">{{ $row['server']->hostname }}</a>
                                <span class="vpm-muted">{{ $human($row['used']) }} / {{ $row['limitGb'] }} GB · {{ $row['state'] }}</span>
                            </div>
                        @endforeach
                    @endif
                </x-filament::section>

                <x-filament::section>
                    <x-slot name="heading">Traffic per node</x-slot>
                    @forelse ($perNode as $node)
                        <div class="vpm-kv">
                            <strong>{{ $node->node }} <span class="vpm-faint">({{ $node->vms }} VMs)</span></strong>
                            <span class="vpm-muted">in {{ $human((int) $node->in_b) }} · out {{ $human((int) $node->out_b) }}</span>
                        </div>
                    @empty
                        <p class="vpm-muted">No data.</p>
                    @endforelse
                </x-filament::section>

                <x-filament::section>
                    <x-slot name="heading">IP pool stock</x-slot>
                    @forelse ($pools as $pool)
                        <div class="vpm-kv">
                            <strong>{{ $pool['name'] }}@unless ($pool['enabled']) <span class="vpm-faint">(disabled)</span>@endunless</strong>
                            <span class="{{ $pool['free'] <= 5 ? 'vpm-low' : 'vpm-muted' }}">{{ $pool['free'] }} free / {{ $pool['total'] }}</span>
                        </div>
                    @empty
                        <p class="vpm-muted">No IP pools.</p>
                    @endforelse
                </x-filament::section>
            </div>
        </div>

        {{-- DDoS history --}}
        <x-filament::section>
            <x-slot name="heading">DDoS attack log</x-slot>
            @if ($events->isEmpty())
                <p class="vpm-muted">No attacks detected yet.</p>
            @else
                <div class="vpm-scroll">
                    <table>
                        <thead><tr><th>When</th><th>Server</th><th>Direction</th><th>Peak</th><th>Attack #</th><th>Action</th><th>Offline for</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($events as $event)
                            <tr>
                                <td>{{ $event->started_at?->toDayDateTimeString() }}</td>
                                <td>{{ $event->server?->hostname ?? '—' }}</td>
                                <td>{{ $event->direction === 'out' ? 'Outbound' : 'Inbound' }}</td>
                                <td>{{ round($event->peak_mbps) }} Mbps</td>
                                <td>{{ $event->strike }}</td>
                                <td>{{ $event->action === 'stop' ? 'Stopped' : 'Disconnected' }}</td>
                                <td>{{ $event->duration_minutes > 0 ? $event->duration_minutes . ' min' : 'until reviewed' }}</td>
                                <td>{{ ucfirst($event->status) }}@if ($event->ended_at) <span class="vpm-faint">· {{ $event->ended_at->diffForHumans() }}</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Alerts --}}
        <x-filament::section>
            <x-slot name="heading">Recent alerts</x-slot>
            @if ($alerts->isEmpty())
                <p class="vpm-muted">No alerts yet.</p>
            @else
                <div class="vpm-list">
                    @foreach ($alerts as $alert)
                        <div class="vpm-item">
                            <span class="vpm-dot {{ $sevClass($alert->severity) }}"></span>
                            <div>
                                <strong>{{ strtoupper($alert->type) }}</strong>
                                @if ($alert->server) <span class="vpm-muted">· {{ $alert->server->hostname }}</span> @endif
                                <span class="vpm-muted">— {{ $alert->message }}</span>
                                <span class="vpm-faint"> ({{ $alert->created_at?->diffForHumans() }})</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    </div>
    @endif
</x-filament-panels::page>
