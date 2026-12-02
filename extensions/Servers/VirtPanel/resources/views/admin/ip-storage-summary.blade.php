@php
    $stats = $getLivewire()->summaryStats();
@endphp

@if (count($stats) > 0)
    <style>
        .vp-ips-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        @media (min-width: 640px) { .vp-ips-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; } }
        .vp-ips-card { position: relative; overflow: hidden; padding: .75rem .875rem; border-radius: 1rem; border: 1px solid rgba(15, 23, 42, .10); background: rgba(15, 23, 42, .02); min-width: 0; }
        .dark .vp-ips-card { border-color: rgba(255, 255, 255, .08); background: rgba(255, 255, 255, .025); }
        .vp-ips-card::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: .1875rem; background: var(--vp-c); }
        .vp-ips-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .vp-ips-label { font-size: .75rem; font-weight: 500; }
        .vp-ips-icon { flex: none; width: 1.75rem; height: 1.75rem; border-radius: .5rem; display: flex; align-items: center; justify-content: center; color: var(--vp-c); background: color-mix(in srgb, var(--vp-c) 14%, transparent); }
        .vp-ips-value { font-size: 1.5rem; line-height: 2rem; font-weight: 700; letter-spacing: -.01em; margin-top: .125rem; }
        .vp-ips-sub { font-size: .6875rem; }
        .vp-ips-track { height: .25rem; border-radius: 9999px; background: rgba(148, 163, 184, .25); overflow: hidden; margin-top: .375rem; }
        .vp-ips-fill { height: 100%; border-radius: 9999px; background: var(--vp-c); }
    </style>

    <div class="vp-ips-grid">
        @foreach ($stats as $stat)
            @php
                $color = match ($stat['tone']) {
                    'success' => '#22c55e',
                    'danger' => '#ef4444',
                    'warning' => '#f59e0b',
                    'primary' => '#3b82f6',
                    default => '#94a3b8',
                };
                $share = ($stat['of'] ?? 0) > 0 ? round($stat['value'] / $stat['of'] * 100) : null;
            @endphp
            <div class="vp-ips-card" style="--vp-c: {{ $color }};">
                <div class="vp-ips-head">
                    <span class="vp-ips-label text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</span>
                    <span class="vp-ips-icon"><x-filament::icon :icon="$stat['icon']" class="size-4" /></span>
                </div>
                <div class="vp-ips-value text-gray-950 dark:text-white">{{ number_format($stat['value']) }}</div>
                @if ($share !== null)
                    <div class="vp-ips-track"><div class="vp-ips-fill" style="width:{{ max($stat['value'] > 0 ? 2 : 0, $share) }}%;"></div></div>
                    <div class="vp-ips-sub text-gray-500 dark:text-gray-400" style="margin-top:.25rem;">{{ $share }}% of all IPs</div>
                @else
                    <div class="vp-ips-sub text-gray-500 dark:text-gray-400" style="margin-top:.5rem;">in storage</div>
                @endif
            </div>
        @endforeach
    </div>
@endif
