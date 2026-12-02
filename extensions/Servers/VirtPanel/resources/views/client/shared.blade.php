@php
    $stateColor = [
        'running' => 'var(--vp-ok)', 'stopped' => 'var(--vp-idle)', 'paused' => 'var(--vp-warn)',
        'suspended' => 'var(--vp-bad)', 'installing' => 'var(--vp-info)', 'unknown' => 'var(--vp-idle)',
    ];
    $barColor = fn ($pct) => $pct >= 90 ? 'var(--vp-bad)' : ($pct >= 70 ? 'var(--vp-warn)' : 'var(--vp-ok)');
@endphp
<div class="vpd vp-tokens" style="max-width:72rem; margin:0 auto; padding:1rem; display:flex; flex-direction:column; gap:1.1rem; min-width:0;">
    <x-virtpanel::theme />
    <style>
        .vpd-grid { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 768px) { .vpd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .vpd-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .vpd-stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 768px) { .vpd-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .vpd-card { display: flex; flex-direction: column; gap: .85rem; padding: 1.1rem; min-width: 0; text-decoration: none; transition: border-color .15s, transform .15s; }
        .vpd-card:hover { border-color: var(--vp-accent); transform: translateY(-1px); }
        .vpd-row { display: flex; align-items: flex-start; justify-content: space-between; gap: .6rem; min-width: 0; }
        .vpd-name { font-size: 1rem; font-weight: 700; overflow-wrap: anywhere; }
        .vpd-state { display: inline-flex; align-items: center; gap: .4rem; flex-shrink: 0; padding: .2rem .6rem; border-radius: 9999px; font-size: .75rem; font-weight: 700; background: var(--vp-surface-2); }
        .vpd-state i { width: .5rem; height: .5rem; border-radius: 9999px; }
        .vpd-meta { font-size: .8125rem; overflow-wrap: anywhere; }
        .vpd-tag { display: inline-block; padding: .15rem .55rem; border-radius: .4rem; font-size: .6875rem; font-weight: 700; background: var(--vp-accent-soft); color: var(--vp-accent-text); }
        .vpd-bars { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
        .vpd-bar-label { display: flex; justify-content: space-between; font-size: .6875rem; font-weight: 600; margin-bottom: .25rem; }
        .vpd-bar { height: .4rem; border-radius: 9999px; background: var(--vp-surface-2); overflow: hidden; }
        .vpd-bar > div { height: 100%; border-radius: 9999px; }
        .vpd-open { margin-top: auto; text-align: center; padding: .55rem; border-radius: .65rem; background: var(--vp-accent); color: var(--vp-on-accent); font-size: .875rem; font-weight: 600; }
        .vpd-seg { display: inline-flex; max-width: 100%; padding: .25rem; gap: .25rem; border-radius: .75rem; background: var(--vp-surface-2); }
        .vpd-seg button { padding: .4rem .9rem; border: 0; border-radius: .55rem; background: transparent; color: inherit; font-size: .8125rem; font-weight: 600; cursor: pointer; opacity: .75; }
        .vpd-seg button.on { background: var(--vp-accent); color: var(--vp-on-accent); opacity: 1; }
        .vpd-search { width: 100%; padding: .6rem .9rem; border-radius: .75rem; border: 1px solid var(--vp-border); background: transparent; color: inherit; font-size: .9375rem; }
        .vpd-tools { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
        .vpd-tools .vpd-search { flex: 1 1 14rem; }
    </style>

    <div>
        <h1 class="text-xl font-semibold tracking-tight text-base">{{ __('virtpanel::virtpanel.shared_title') }}</h1>
        <p class="mt-1 text-sm text-muted">{{ __('virtpanel::virtpanel.shared_intro') }}</p>
    </div>

    @if($pending->isNotEmpty())
        <div class="rounded-2xl border border-base/5 bg-background-secondary" style="padding:1.25rem; display:flex; flex-direction:column; gap:.9rem;">
            <h2 class="text-base font-semibold text-base">{{ __('virtpanel::virtpanel.shared_pending_title') }}</h2>
            @foreach($pending as $invite)
                <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.6rem 1rem;">
                    <div style="min-width:0;">
                        <p class="text-sm font-semibold text-base" style="overflow-wrap:anywhere;">{{ $invite->server?->hostname ?? '—' }}</p>
                        <p class="text-xs text-muted">{{ __('virtpanel::virtpanel.shared_by', ['owner' => $invite->owner?->name ?: $invite->owner?->email]) }}</p>
                        <p class="mt-1 text-xs text-muted">{{ collect($invite->permissions)->map(fn ($key) => $permissionMeta[$key][0] ?? $key)->implode(' · ') }}</p>
                    </div>
                    @if($verified)
                        <button type="button" wire:click="accept({{ $invite->id }})" wire:loading.attr="disabled"
                                style="background:var(--vp-ok); color:var(--vp-on-ok); padding:.55rem 1.1rem; border:0; border-radius:.6rem; font-weight:600; font-size:.875rem; cursor:pointer;">
                            {{ __('virtpanel::virtpanel.shared_accept') }}
                        </button>
                    @endif
                </div>
            @endforeach
            @unless($verified)
                <p class="text-xs text-muted">{{ __('virtpanel::virtpanel.shared_open_link_hint') }}</p>
            @endunless
        </div>
    @endif

    <div class="vpd-tools">
        <input type="search" class="vpd-search text-base" wire:model.live.debounce.300ms="search"
               placeholder="{{ __('virtpanel::virtpanel.dashboard_search') }}" autocomplete="off">
    </div>

    @if($entries->isEmpty())
        <div class="rounded-2xl border border-base/5 bg-background-secondary" style="padding:2rem; text-align:center;">
            <p class="text-sm text-muted">
                {{ $total === 0 ? __('virtpanel::virtpanel.shared_empty') : __('virtpanel::virtpanel.dashboard_no_match') }}
            </p>
        </div>
    @else
        <div class="vpd-grid">
            @foreach($entries as $e)
                <a href="{{ $e['url'] }}" wire:navigate wire:key="srv-{{ $e['id'] }}" class="vpd-card rounded-2xl border border-base/5 bg-background-secondary text-base">
                    <div class="vpd-row">
                        <div style="min-width:0;">
                            <p class="vpd-name">{{ $e['hostname'] }}</p>
                            <p class="vpd-meta text-muted">
                                {{ $e['ip'] ?? '—' }}@if($e['os']) · {{ $e['os'] }}@endif
                            </p>
                        </div>
                        <span class="vpd-state">
                            <i style="background: {{ $stateColor[$e['state']] }};"></i>{{ __('virtpanel::virtpanel.state_' . $e['state']) }}
                        </span>
                    </div>

                    @if($e['kind'] === 'shared')
                        <div>
                            <span class="vpd-tag">{{ __('virtpanel::virtpanel.shared_by', ['owner' => $e['owner']]) }}</span>
                            <p class="mt-1 text-xs text-muted">
                                {{ collect($e['permissions'])->map(fn ($key) => $permissionMeta[$key][0] ?? $key)->implode(' · ') }}
                            </p>
                        </div>
                    @endif

                    @if($e['cpu'] !== null)
                        <div class="vpd-bars">
                            <div>
                                <div class="vpd-bar-label"><span>CPU</span><span>{{ $e['cpu'] }}%</span></div>
                                <div class="vpd-bar"><div style="width: {{ $e['cpu'] }}%; background: {{ $barColor($e['cpu']) }};"></div></div>
                            </div>
                            <div>
                                <div class="vpd-bar-label"><span>RAM</span><span>{{ $e['mem'] ?? 0 }}%</span></div>
                                <div class="vpd-bar"><div style="width: {{ $e['mem'] ?? 0 }}%; background: {{ $barColor($e['mem'] ?? 0) }};"></div></div>
                            </div>
                        </div>
                    @endif

                    @if($e['traffic'])
                        <p class="vpd-meta text-muted">
                            {{ __('virtpanel::virtpanel.dashboard_traffic') }}:
                            <b class="text-base">{{ $human($e['traffic']['used']) }}</b>
                            @if($e['traffic']['limit_gb'] > 0)
                                / {{ $e['traffic']['limit_gb'] }} GB ({{ $e['traffic']['percent'] }}%)
                            @else
                                · {{ __('virtpanel::manage.traffic_unlimited') }}
                            @endif
                        </p>
                    @endif

                    <span class="vpd-open">{{ __('virtpanel::virtpanel.dashboard_open') }}</span>
                </a>
            @endforeach
        </div>
    @endif
</div>
