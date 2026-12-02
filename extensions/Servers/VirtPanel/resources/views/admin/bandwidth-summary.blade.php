@php
    $data = $getLivewire()->clusterTotals();
    $cards = $data['clusters'] ?? [];
    $mode = $data['mode'] ?? 'out';
    $human = fn ($b) => \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::human($b);
    $gib = \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::GIB;
    $modeLabel = ['in' => 'inbound counted', 'out' => 'outbound counted', 'both' => 'in + out counted'][$mode] ?? $mode;
    $countsIn = in_array($mode, ['in', 'both'], true);
    $countsOut = in_array($mode, ['out', 'both'], true);
@endphp

@if (count($cards) > 0)
    <style>
        .vp-bws { display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; margin-bottom: .5rem; }
        @media (min-width: 700px) { .vp-bws { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1200px) { .vp-bws { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .vp-bwsc { position: relative; padding: 1rem; border-radius: 1rem; border: 1px solid rgba(15, 23, 42, .10); background: rgba(15, 23, 42, .02); min-width: 0; overflow: hidden; }
        .dark .vp-bwsc { border-color: rgba(255, 255, 255, .08); background: rgba(255, 255, 255, .025); }
        .vp-bwsc::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: .25rem; background: var(--vp-c, #94a3b8); }
        .vp-bwsc-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .vp-bwsc-name { font-weight: 600; font-size: .9375rem; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .vp-bwsc-pill { font-size: .6875rem; padding: .125rem .5rem; border-radius: 9999px; white-space: nowrap; background: rgba(148, 163, 184, .18); }
        .vp-bwsc-main { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; margin-top: .625rem; flex-wrap: wrap; }
        .vp-bwsc-used { font-size: 1.625rem; font-weight: 700; line-height: 2rem; letter-spacing: -.01em; }
        .vp-bwsc-of { font-size: .8125rem; font-weight: 400; }
        .vp-bwsc-pct { font-size: .8125rem; font-weight: 600; padding: .125rem .5rem; border-radius: 9999px; color: var(--vp-c); background: color-mix(in srgb, var(--vp-c) 15%, transparent); }
        .vp-bwsc-track { height: .5rem; border-radius: 9999px; background: rgba(148, 163, 184, .25); overflow: hidden; margin-top: .625rem; }
        .vp-bwsc-fill { height: 100%; border-radius: 9999px; background: var(--vp-c); }
        .vp-bwsc-sub { font-size: .75rem; margin-top: .375rem; }
        .vp-bwsc-tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; margin-top: .875rem; }
        .vp-bwsc-tile { padding: .5rem .625rem; border-radius: .625rem; background: rgba(148, 163, 184, .12); min-width: 0; }
        .vp-bwsc-tile-l { display: flex; align-items: center; gap: .25rem; font-size: .6875rem; text-transform: uppercase; letter-spacing: .03em; }
        .vp-bwsc-tile-v { font-size: .9375rem; font-weight: 600; margin-top: .125rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .vp-bwsc-on { outline: 1px solid color-mix(in srgb, var(--vp-c) 45%, transparent); }
        .vp-bwsc-chips { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .75rem; }
        .vp-bwsc-chip { font-size: .75rem; padding: .1875rem .5rem; border-radius: 9999px; white-space: nowrap; }
        .vp-bwsc-chip-extra { color: #16a34a; background: rgba(34, 197, 94, .14); }
        .vp-bwsc-chip-none { color: #64748b; background: rgba(148, 163, 184, .18); }
        .dark .vp-bwsc-chip-none { color: #cbd5e1; }
        .vp-bwsc-chip-bad { color: #dc2626; background: rgba(239, 68, 68, .14); font-weight: 600; }
        .dark .vp-bwsc-chip-bad { color: #f87171; }
    </style>

    <div class="vp-bws">
        @foreach ($cards as $c)
            @php
                $color = '#3b82f6';
            @endphp
            <div class="vp-bwsc" style="--vp-c: {{ $color }};">
                <div class="vp-bwsc-head">
                    <span class="vp-bwsc-name text-gray-950 dark:text-white" title="{{ $c['name'] }}">{{ $c['name'] }}</span>
                    <span class="vp-bwsc-pill text-gray-600 dark:text-gray-300">{{ $c['servers'] }} {{ \Illuminate\Support\Str::plural('server', $c['servers']) }}</span>
                </div>

                <div class="vp-bwsc-main">
                    <div class="vp-bwsc-used text-gray-950 dark:text-white">{{ $human($c['used']) }}</div>
                    <span class="vp-bwsc-pct" title="No limit on clusters" style="font-size:1rem;line-height:1.25rem;">∞</span>
                </div>
                <div class="vp-bwsc-sub text-gray-500 dark:text-gray-400">Used this cycle · no cluster limit</div>

                <div class="vp-bwsc-tiles">
                    <div class="vp-bwsc-tile {{ $countsIn ? 'vp-bwsc-on' : '' }}">
                        <div class="vp-bwsc-tile-l text-gray-500 dark:text-gray-400"><x-filament::icon icon="heroicon-m-arrow-down-tray" style="width:.875rem;height:.875rem;" /> Inbound</div>
                        <div class="vp-bwsc-tile-v text-gray-950 dark:text-white">{{ $human($c['in']) }}</div>
                    </div>
                    <div class="vp-bwsc-tile {{ $countsOut ? 'vp-bwsc-on' : '' }}">
                        <div class="vp-bwsc-tile-l text-gray-500 dark:text-gray-400"><x-filament::icon icon="heroicon-m-arrow-up-tray" style="width:.875rem;height:.875rem;" /> Outbound</div>
                        <div class="vp-bwsc-tile-v text-gray-950 dark:text-white">{{ $human($c['out']) }}</div>
                    </div>
                </div>

                @if ($c['extra'] > 0 || $c['restricted'] > 0)
                    <div class="vp-bwsc-chips">
                        @if ($c['extra'] > 0)
                            <span class="vp-bwsc-chip vp-bwsc-chip-extra">+{{ $c['extra'] }} GB extra sold</span>
                        @endif
                        @if ($c['restricted'] > 0)
                            <span class="vp-bwsc-chip vp-bwsc-chip-bad">{{ $c['restricted'] }} restricted now</span>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    <p class="text-xs text-gray-500 dark:text-gray-400" style="margin:0 0 .75rem;">This billing cycle · {{ $modeLabel }} (outlined box = counted) · updates every minute</p>
@endif
