@php
    $human = fn ($bytes) => \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::human($bytes);
    $barClass = $percent >= 100 ? 'vp-bar-bad' : ($percent >= 80 ? 'vp-bar-warn' : 'vp-bar-ok');
    $modeLabel = match ($mode) {
        'both' => __('virtpanel::manage.traffic_mode_both'),
        'in' => __('virtpanel::manage.traffic_mode_in'),
        default => __('virtpanel::manage.traffic_mode_out'),
    };
@endphp
<x-virtpanel::layout :server="$server" :service="$service">
    <div style="display:flex; flex-direction:column; gap:1.25rem; min-width:0;">

        @if($state === 'throttled')
            <div class="vp-card" style="border-color:var(--vp-warn);">
                <p class="vp-note" style="background:transparent; padding:0; font-size:.875rem; color:var(--vp-text);">
                    <x-ri-speed-line />
                    <span>{{ __('virtpanel::manage.traffic_state_throttled') }}</span>
                </p>
            </div>
        @elseif(in_array($state, ['suspended', 'review'], true))
            <div class="vp-card" style="border-color:var(--vp-bad);">
                <p class="vp-note" style="background:transparent; padding:0; font-size:.875rem; color:var(--vp-text);">
                    <x-ri-forbid-line />
                    <span>{{ $state === 'review' ? __('virtpanel::manage.traffic_state_review') : __('virtpanel::manage.traffic_state_suspended') }}</span>
                </p>
            </div>
        @endif

        <x-virtpanel::card :title="__('virtpanel::manage.traffic_usage_title')" icon="ri-exchange-line">
            <div style="display:flex; flex-direction:column; gap:1rem;">
                <div class="vp-between">
                    <div style="min-width:0;">
                        <p class="vp-big">{{ $human($usedBytes) }}
                            <small>
                                @if($limitGb > 0)
                                    / {{ $limitGb }} GB
                                @else
                                    · {{ __('virtpanel::manage.traffic_unlimited') }}
                                @endif
                            </small>
                        </p>
                        <p class="text-xs text-muted" style="margin-top:.25rem;">{{ __('virtpanel::manage.traffic_counted', ['mode' => $modeLabel]) }}</p>
                    </div>
                    @if($limitGb > 0)
                        <span style="font-size:1.125rem; font-weight:700; color:var(--vp-text);">{{ $percent }}%</span>
                    @endif
                </div>

                @if($limitGb > 0)
                    <div class="vp-bar"><div class="{{ $barClass }}" style="width: {{ $percent }}%; height:100%;"></div></div>
                @endif

                <div class="vp-grid vp-grid-3" style="gap:.75rem;">
                    <div class="vp-stat"><small>{{ __('virtpanel::manage.traffic_in') }}</small><strong>{{ $human($inBytes) }}</strong></div>
                    <div class="vp-stat"><small>{{ __('virtpanel::manage.traffic_out') }}</small><strong>{{ $human($outBytes) }}</strong></div>
                    <div class="vp-stat"><small>{{ __('virtpanel::manage.traffic_resets') }}</small><strong>{{ $cycleEnd->toFormattedDateString() }}</strong></div>
                </div>

                @if($limitGb > 0)
                    <p class="vp-note">
                        <x-ri-information-line />
                        <span>{{ __('virtpanel::manage.traffic_action_' . $action) }}</span>
                    </p>
                @endif

                @if($limitGb > 0 && count($plans) === 0 && $buyUrl)
                    <div class="vp-end">
                        <a href="{{ $buyUrl }}" wire:navigate class="vp-btn-outline" style="width:100%; justify-content:center;">
                            <x-ri-add-circle-line />
                            {{ __('virtpanel::manage.traffic_buy_more') }}
                        </a>
                    </div>
                @endif

                @if($limitGb > 0 && count($plans) > 0)
                    @if($pendingRequest)
                        <p class="vp-note">
                            <x-ri-time-line />
                            <span>{{ __('virtpanel::manage.traffic_request_waiting', ['plan' => $pendingRequest->plan_name, 'gb' => $pendingRequest->extra_gb]) }}</span>
                        </p>
                    @else
                        <div class="vp-end">
                            <button type="button" wire:click="openPlans" class="vp-btn-outline" style="width:100%; justify-content:center;">
                                <x-ri-add-circle-line />
                                {{ __('virtpanel::manage.traffic_buy_more') }}
                            </button>
                        </div>
                    @endif
                @endif

                <p class="text-xs text-muted">
                    @if($lastPolled)
                        {{ __('virtpanel::manage.traffic_updated', ['time' => $lastPolled->diffForHumans()]) }}
                    @else
                        {{ __('virtpanel::manage.traffic_waiting') }}
                    @endif
                </p>
            </div>
        </x-virtpanel::card>

        <x-virtpanel::card :title="__('virtpanel::manage.traffic_chart_title')" icon="ri-bar-chart-2-line">
            <div x-data="{ tip: '' }" style="display:flex; flex-direction:column; gap:.9rem;">
                <div class="vp-between">
                    <div class="vp-seg">
                        @foreach(['hour', 'day', 'week', 'month'] as $tf)
                            <button type="button" wire:click="setTimeframe('{{ $tf }}')" @class(['on' => $timeframe === $tf])>
                                {{ __('virtpanel::virtpanel.timeframe_' . $tf) }}
                            </button>
                        @endforeach
                    </div>
                    <span wire:loading class="text-xs text-muted">{{ __('virtpanel::manage.traffic_loading') }}</span>
                </div>

                @if($chart['error'])
                    <p class="vp-note">
                        <x-ri-information-line />
                        <span>{{ __('virtpanel::manage.traffic_chart_unavailable') }}</span>
                    </p>
                @else
                    <div class="vp-legend">
                        <span><i style="background:var(--vp-accent);"></i>{{ __('virtpanel::manage.traffic_out') }} · {{ $human($chart['out']) }}</span>
                        <span><i style="background:var(--vp-accent); opacity:.4;"></i>{{ __('virtpanel::manage.traffic_in') }} · {{ $human($chart['in']) }}</span>
                    </div>

                    <div class="vp-chart">
                        @foreach($chart['buckets'] as $bucket)
                            @php
                                $total = $bucket['in'] + $bucket['out'];
                                $height = $total > 0 ? max(4, round($total / $chart['peak'] * 100)) : 2;
                                $tip = $bucket['label'] . ' — ' . __('virtpanel::manage.traffic_out') . ' ' . $human($bucket['out']) . ', ' . __('virtpanel::manage.traffic_in') . ' ' . $human($bucket['in']);
                            @endphp
                            <div class="vp-col" title="{{ $tip }}" x-on:click="tip = @js($tip)">
                                <div class="vp-stack" style="height: {{ $height }}%;">
                                    @if($total > 0)
                                        <i style="flex: {{ max(1, $bucket['in']) }}; background:var(--vp-accent); opacity:.4;"></i>
                                        <i style="flex: {{ max(1, $bucket['out']) }}; background:var(--vp-accent);"></i>
                                    @else
                                        <i style="flex:1; background:var(--vp-border);"></i>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if(count($chart['buckets']) > 0)
                        <div class="vp-chart-axis">
                            <span>{{ $chart['buckets'][0]['label'] }}</span>
                            <span>&nbsp;</span>
                            <span>{{ $chart['buckets'][count($chart['buckets']) - 1]['label'] }}</span>
                        </div>
                    @endif

                    <p class="text-xs text-muted" x-text="tip || @js(__('virtpanel::manage.traffic_tap_hint'))"></p>
                    <p class="text-xs text-muted">{{ $chart['source'] === 'live' ? __('virtpanel::manage.traffic_source_live') : __('virtpanel::manage.traffic_source_quota') }}</p>
                @endif
            </div>
        </x-virtpanel::card>
        @if($showPlans)
            <div class="vp-pop-wrap" wire:click.self="closePlans" x-data @keydown.escape.window="$wire.closePlans()">
                <div class="vp-pop" role="dialog" aria-modal="true" aria-labelledby="vp-plans-title">
                    <div class="vp-pop-head">
                        <div>
                            <h3 id="vp-plans-title">{{ __('virtpanel::manage.traffic_plans_title') }}</h3>
                            <p>{{ __('virtpanel::manage.traffic_plans_intro') }}</p>
                        </div>
                        <button type="button" class="vp-pop-x" wire:click="closePlans" aria-label="{{ __('virtpanel::manage.cancel') }}">
                            <x-ri-close-line />
                        </button>
                    </div>

                    <div class="vp-pop-body">
                        @foreach($plans as $plan)
                            <div class="vp-plan" wire:key="plan-{{ $plan['id'] }}">
                                <div class="vp-plan-top">
                                    <span class="vp-plan-name">{{ $plan['name'] }}</span>
                                    <span class="vp-plan-gb">{{ __('virtpanel::manage.traffic_plans_gb', ['gb' => $plan['gb']]) }}</span>
                                </div>
                                @if($plan['price'] !== '')
                                    <div class="vp-plan-price">
                                        <strong>{{ $plan['price'] }}</strong>
                                        <span>{{ __('virtpanel::manage.traffic_plans_per_month') }}</span>
                                    </div>
                                @endif
                                <button type="button" class="vp-plan-btn" wire:click="requestPlan({{ $plan['id'] }})" wire:loading.attr="disabled">
                                    <x-ri-add-circle-line />
                                    {{ $autoApprove ? __('virtpanel::manage.traffic_plans_get') : __('virtpanel::manage.traffic_plans_request') }}
                                </button>
                            </div>
                        @endforeach
                    </div>

                    <div class="vp-pop-foot">
                        {{ $autoApprove ? __('virtpanel::manage.traffic_plans_note_auto') : __('virtpanel::manage.traffic_plans_note') }}
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-virtpanel::layout>
