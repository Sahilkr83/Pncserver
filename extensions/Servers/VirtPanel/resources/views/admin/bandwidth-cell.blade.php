@php
    /** @var \Paymenter\Extensions\Servers\VirtPanel\Models\Server $server */
    $server = $getRecord();
    $id = (int) $server->id;

    $ts = new \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
    $gib = \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::GIB;
    $human = fn ($b) => \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::human($b);

    $settings = $server->effectiveSettings();
    $limitGb = $ts->limitGb($server, $settings);
    $baseGb = $ts->baseLimitGb($server, $settings);
    $extraGb = $baseGb > 0 ? max(0, (int) $server->traffic_extra_gb) : 0;
    $used = $ts->used($server);
    $pct = $limitGb > 0 ? ($used / ($limitGb * $gib)) * 100 : null;
    $state = $server->traffic_state ?: 'ok';
    $mode = $ts->mode();
    $action = $ts->actionFor($settings);

    $source = $server->traffic_limit_override_gb !== null
        ? 'Custom limit (admin)'
        : ((int) ($settings['traffic_limit_gb'] ?? 0) > 0
            ? 'Plan / configurable option'
            : ((int) \Paymenter\Extensions\Servers\VirtPanel\Models\Setting::get('traffic_default_limit_gb', 0) > 0 ? 'Global default' : 'No limit'));

    $cycleStart = $ts->cycleStart($server);
    $cycleEnd = $ts->cycleEnd($server);
    $cycleDays = max(1, $cycleStart->diffInDays($cycleEnd));
    $elapsed = max(1, min($cycleDays, (int) ceil($cycleStart->diffInHours(now()) / 24)));
    $projected = (int) round($used / $elapsed * $cycleDays);

    $color = $pct === null ? '#94a3b8' : ($pct >= 100 ? '#ef4444' : ($pct >= 80 ? '#f59e0b' : '#22c55e'));
    $badgeColor = $pct === null ? 'gray' : ($pct >= 100 ? 'danger' : ($pct >= 80 ? 'warning' : 'success'));
    $stateColor = match ($state) { 'throttled' => 'warning', 'suspended', 'review' => 'danger', default => 'success' };

    $daily = [];
    try {
        $daily = $ts->daily($server, 7);
    } catch (\Throwable $e) {
        $daily = [];
    }
    $dailyBytes = array_map(fn ($d) => $ts->billable((int) $d['in'], (int) $d['out']), $daily);
    $dailyMax = max(1, ...($dailyBytes ?: [1]));

    $overPace = $limitGb > 0 && $projected > $limitGb * $gib;
    $customer = $server->service?->user?->name;
    $plan = $server->service?->product?->name;
    $subtitle = trim(($customer ?: '') . ($customer && $plan ? ' · ' : '') . ($plan ?: ''));
    $left = $limitGb > 0 ? max(0, $limitGb * $gib - $used) : null;
    $daysLeft = max(0, (int) now()->startOfDay()->diffInDays($cycleEnd->copy()->startOfDay()));
    $stripe = $state !== 'ok' ? '#ef4444' : $color;

    $label = 'text-gray-500 dark:text-gray-400';
    $labelStyle = 'font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;line-height:1.2;';
    $value = 'text-sm text-gray-950 dark:text-white';
    $row = 'display:grid;grid-template-columns:6.5rem minmax(0,1fr);gap:.5rem;align-items:baseline;';
@endphp

<div x-data="{ open: false }" x-on:click.stop class="vp-bwbox" style="--vp-c: {{ $stripe }};">
    <style>
        .vp-bwbox { position: relative; min-width: 0; width: 100%; box-sizing: border-box; margin: .5rem 0; padding: .875rem .875rem .875rem 1.25rem; border: 1px solid rgba(15, 23, 42, .10); border-radius: 1rem; background: rgba(15, 23, 42, .02); overflow: hidden; transition: border-color .15s, background .15s; }
        .vp-bwbox::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: .25rem; background: var(--vp-c); }
        .vp-bwbox:hover { border-color: rgba(15, 23, 42, .18); }
        .dark .vp-bwbox { border-color: rgba(255, 255, 255, .08); background: rgba(255, 255, 255, .025); }
        .dark .vp-bwbox:hover { border-color: rgba(255, 255, 255, .15); }
        .vp-bwhead { display: grid; align-items: center; grid-template-columns: minmax(0, 1fr) auto 2rem; column-gap: .625rem; }
        .vp-bwname { display: block; font-size: .9375rem; font-weight: 600; line-height: 1.25rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .vp-bwsub { display: block; font-size: .75rem; line-height: 1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .vp-bwpct { font-size: .8125rem; font-weight: 600; min-width: 2.75rem; text-align: center; padding: .1875rem .5rem; border-radius: 9999px; color: var(--vp-c); background: color-mix(in srgb, var(--vp-c) 15%, transparent); }
        .vp-bwpct-none { color: #64748b; background: rgba(148, 163, 184, .18); }
        .dark .vp-bwpct-none { color: #cbd5e1; }
        .vp-bwbtn { display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; background: none; border: 0; border-radius: .625rem; padding: 0; cursor: pointer; }
        .vp-bwbtn:hover { background: rgba(15, 23, 42, .06); }
        .dark .vp-bwbtn:hover { background: rgba(255, 255, 255, .08); }
        .vp-bwtrack { height: .5rem; border-radius: 9999px; background: rgba(148, 163, 184, .25); overflow: hidden; margin-top: .625rem; }
        .vp-bwtrack-none { background: repeating-linear-gradient(135deg, rgba(148, 163, 184, .22) 0 6px, rgba(148, 163, 184, .10) 6px 12px); }
        .vp-bwfill { height: 100%; border-radius: 9999px; background: var(--vp-c); }
        .vp-bwmeta { display: flex; align-items: center; justify-content: space-between; gap: .375rem .5rem; flex-wrap: wrap; margin-top: .5rem; font-size: .8125rem; }
        .vp-bwchip { display: inline-flex; align-items: center; font-size: .6875rem; font-weight: 600; padding: .125rem .5rem; border-radius: 9999px; white-space: nowrap; }
        .vp-bwchip-extra { color: #16a34a; background: rgba(34, 197, 94, .14); }
        .vp-bwchip-warn { color: #d97706; background: rgba(245, 158, 11, .15); }
        .vp-bwchip-bad { color: #dc2626; background: rgba(239, 68, 68, .14); }
        .dark .vp-bwchip-bad { color: #f87171; }
        .vp-bwdetail { margin-top: .875rem; padding-top: .875rem; border-top: 1px solid rgba(15, 23, 42, .08); }
        .dark .vp-bwdetail { border-top-color: rgba(255, 255, 255, .07); }
        .vp-bwtiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        @media (min-width: 768px) { .vp-bwtiles { grid-template-columns: repeat(4, minmax(0, 1fr)); } .vp-bwbox { padding: 1rem 1.25rem 1rem 1.5rem; } }
        .vp-bwtile { padding: .5rem .625rem; border-radius: .625rem; background: rgba(148, 163, 184, .12); min-width: 0; }
        .vp-bwtile-l { font-size: .6875rem; text-transform: uppercase; letter-spacing: .03em; }
        .vp-bwtile-v { font-size: .9375rem; font-weight: 600; margin-top: .125rem; overflow-wrap: anywhere; }
        .vp-bwtile-s { font-size: .6875rem; margin-top: .0625rem; }
        .vp-bwinfo { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: .5rem 2rem; margin-top: .875rem; }
        .vp-bwinfo-r { display: flex; justify-content: space-between; gap: .75rem; font-size: .8125rem; padding: .25rem 0; border-bottom: 1px dashed rgba(148, 163, 184, .25); }
        .vp-bwinfo-r > span:last-child { text-align: right; overflow-wrap: anywhere; }
        .vp-bwchart { display: flex; align-items: flex-end; gap: .375rem; height: 3.5rem; margin-top: .375rem; }
        .vp-bwcol { flex: 1 1 0; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; min-width: 0; }
        .vp-bwbar { width: 100%; max-width: 2.25rem; background: var(--vp-c); opacity: .8; border-radius: .25rem .25rem .125rem .125rem; }
        .vp-bwday { font-size: .625rem; margin-top: .125rem; }
        .vp-bwactions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .875rem; padding-top: .875rem; border-top: 1px solid rgba(15, 23, 42, .08); }
        .dark .vp-bwactions { border-top-color: rgba(255, 255, 255, .07); }
        .vp-bwactions > * { flex: 1 1 auto; justify-content: center; }
        @media (min-width: 768px) { .vp-bwactions > * { flex: 0 0 auto; } }
    </style>

    {{-- Header --}}
    <div class="vp-bwhead">
        <div style="min-width:0;">
            <span class="vp-bwname text-gray-950 dark:text-white" title="{{ $server->hostname }}">{{ $server->hostname }}</span>
            @if ($subtitle !== '')
                <span class="vp-bwsub text-gray-500 dark:text-gray-400" title="{{ $subtitle }}">{{ $subtitle }}</span>
            @endif
        </div>
        <span class="vp-bwpct {{ $pct === null ? 'vp-bwpct-none' : '' }}">{{ $pct === null ? '∞' : round($pct) . '%' }}</span>
        <button type="button" x-on:click="open = ! open" class="vp-bwbtn text-gray-600 dark:text-gray-300" title="Show / hide details" aria-label="Show / hide details">
            <x-filament::icon icon="heroicon-m-chevron-down" class="size-5" style="transition:transform .15s;" x-bind:style="open ? 'transform: rotate(180deg)' : ''" />
        </button>
    </div>

    {{-- Usage bar --}}
    <div class="vp-bwtrack {{ $pct === null ? 'vp-bwtrack-none' : '' }}">
        @if ($pct !== null)
            <div class="vp-bwfill" style="width:{{ min(100, max(1, round($pct))) }}%;"></div>
        @endif
    </div>
    <div class="vp-bwmeta">
        <span class="text-gray-500 dark:text-gray-400">
            <span class="text-gray-950 dark:text-white" style="font-weight:600;">{{ $human($used) }}</span>
            {{ $limitGb > 0 ? 'of ' . $limitGb . ' GB' : '· no limit' }}
        </span>
        <span style="display:inline-flex;gap:.375rem;flex-wrap:wrap;">
            @if ($extraGb > 0)
                <span class="vp-bwchip vp-bwchip-extra">+{{ $extraGb }} GB extra</span>
            @endif
            @if ($state === 'throttled')
                <span class="vp-bwchip vp-bwchip-warn">Speed limited</span>
            @elseif ($state !== 'ok')
                <span class="vp-bwchip vp-bwchip-bad">Admin review</span>
            @elseif ($overPace)
                <span class="vp-bwchip vp-bwchip-warn">Will pass limit</span>
            @endif
        </span>
    </div>

    {{-- Details + buttons --}}
    <div x-show="open" x-cloak x-transition.opacity>
        <div class="vp-bwdetail">
            <div class="vp-bwtiles">
                <div class="vp-bwtile">
                    <div class="vp-bwtile-l {{ $label }}">Counted</div>
                    <div class="vp-bwtile-v text-gray-950 dark:text-white">{{ $human($used) }}</div>
                    <div class="vp-bwtile-s {{ $label }}">{{ ['in' => 'inbound', 'out' => 'outbound', 'both' => 'in + out'][$mode] ?? $mode }}</div>
                </div>
                <div class="vp-bwtile">
                    <div class="vp-bwtile-l {{ $label }}">Limit</div>
                    <div class="vp-bwtile-v text-gray-950 dark:text-white">{{ $limitGb > 0 ? $limitGb . ' GB' : 'Unlimited' }}</div>
                    <div class="vp-bwtile-s {{ $label }}">{{ $left !== null ? $human($left) . ' left' : 'no monthly cap' }}</div>
                </div>
                <div class="vp-bwtile">
                    <div class="vp-bwtile-l {{ $label }}">Resets on</div>
                    <div class="vp-bwtile-v text-gray-950 dark:text-white">{{ $cycleEnd->format('d M Y') }}</div>
                    <div class="vp-bwtile-s {{ $label }}">in {{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }}</div>
                </div>
                <div class="vp-bwtile">
                    <div class="vp-bwtile-l {{ $label }}">Projected</div>
                    <div class="vp-bwtile-v {{ $overPace ? 'text-danger-600 dark:text-danger-400' : 'text-gray-950 dark:text-white' }}">{{ $human($projected) }}</div>
                    <div class="vp-bwtile-s {{ $overPace ? 'text-danger-600 dark:text-danger-400' : $label }}">{{ $overPace ? 'passes the limit' : 'at this pace' }}</div>
                </div>
            </div>

            <div class="vp-bwinfo">
                <div class="vp-bwinfo-r"><span class="{{ $label }}">Inbound</span><span class="text-gray-950 dark:text-white">{{ $human((int) $server->traffic_in_bytes) }}</span></div>
                <div class="vp-bwinfo-r"><span class="{{ $label }}">Outbound</span><span class="text-gray-950 dark:text-white">{{ $human((int) $server->traffic_out_bytes) }}</span></div>
                <div class="vp-bwinfo-r"><span class="{{ $label }}">Limit source</span><span class="text-gray-950 dark:text-white">{{ $source }}@if ($extraGb > 0) · {{ $baseGb }} + {{ $extraGb }} GB extra ({{ $server->traffic_extra_permanent ? 'every month' : 'this cycle' }})@endif</span></div>
                <div class="vp-bwinfo-r"><span class="{{ $label }}">At limit</span><span class="text-gray-950 dark:text-white">{{ ['warn' => 'Warn only', 'throttle' => 'Slow down', 'review' => 'Admin review (server stopped)'][$action] ?? $action }}</span></div>
                <div class="vp-bwinfo-r"><span class="{{ $label }}">State</span><span><x-filament::badge :color="$stateColor" size="sm">{{ ['ok' => 'Normal', 'throttled' => 'Speed limited', 'suspended' => 'Stopped (review)', 'review' => 'Stopped (review)'][$state] ?? ucfirst($state) }}</x-filament::badge></span></div>
                <div class="vp-bwinfo-r"><span class="{{ $label }}">Customer</span><span class="text-gray-950 dark:text-white">{{ $customer ?? '—' }}</span></div>
            </div>

            @if ($dailyBytes)
                <div style="margin-top:.875rem;">
                    <div class="{{ $label }}" style="{{ $labelStyle }}">Last 7 days</div>
                    <div class="vp-bwchart">
                        @foreach ($dailyBytes as $i => $b)
                            <div class="vp-bwcol" title="{{ $daily[$i]['date'] }}: {{ $human($b) }}">
                                <div class="vp-bwbar" style="height:{{ max(4, round($b / $dailyMax * 70)) }}%;"></div>
                            </div>
                        @endforeach
                    </div>
                    <div style="display:flex;gap:.375rem;">
                        @foreach ($daily as $d)
                            <div class="vp-bwday {{ $label }}" style="flex:1 1 0;text-align:center;">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('D') }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="vp-bwactions">
                <x-filament::button size="sm" color="success" outlined wire:click="mountAction('serverExtraBandwidth', { id: {{ $id }} })">Extra bandwidth</x-filament::button>
                <x-filament::button size="sm" color="primary" outlined wire:click="mountAction('serverSetLimit', { id: {{ $id }} })">Set limit</x-filament::button>
                <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('serverResetTraffic', { id: {{ $id }} })">Reset usage</x-filament::button>
                @if ($state !== 'ok')
                    <x-filament::button size="sm" color="warning" outlined wire:click="mountAction('serverLiftRestriction', { id: {{ $id }} })">Lift restriction</x-filament::button>
                @endif
                <x-filament::button size="sm" color="gray" outlined tag="a" :href="\Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource::getUrl('view', ['record' => $server])">View</x-filament::button>
            </div>
        </div>
    </div>
</div>
