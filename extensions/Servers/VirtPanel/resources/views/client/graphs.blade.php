<x-virtpanel::layout :server="$server" :service="$service">
    @assets
        <script src="https://cdn.jsdelivr.net/npm/apexcharts@3/dist/apexcharts.min.js"></script>
    @endassets

    @php
        $timeframes = ['hour', 'day', 'week', 'month'];
        $chartCards = [
            ['key' => 'cpu', 'icon' => 'ri-cpu-line', 'title' => __('virtpanel::virtpanel.graphs_cpu_title')],
            ['key' => 'mem', 'icon' => 'ri-database-2-line', 'title' => __('virtpanel::virtpanel.graphs_mem_title')],
            ['key' => 'net', 'icon' => 'ri-global-line', 'title' => __('virtpanel::virtpanel.graphs_net_title')],
            ['key' => 'disk', 'icon' => 'ri-hard-drive-2-line', 'title' => __('virtpanel::virtpanel.graphs_disk_title')],
        ];
    @endphp

    <div
        class="space-y-6"
        x-data="pveGraphs"
        x-on:pve-graphs-state.window="onState($event.detail)"
    >
        <x-virtpanel::card>
            <div class="flex flex-col flex-wrap items-start justify-between gap-4 sm:flex-row sm:items-center">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <x-ri-pulse-line class="size-5" />
                    </span>
                    <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::virtpanel.graphs') }}</h2>
                </div>
                <div class="flex rounded-xl border border-base/5 bg-background p-1">
                    @foreach($timeframes as $tf)
                        <button
                            type="button"
                            wire:click="setTimeframe('{{ $tf }}')"
                            x-on:click="loading = true; empty = false"
                            @class([
                                'rounded-lg px-3.5 py-1.5 text-sm font-semibold transition-all duration-200 active:scale-[0.98]',
                                'bg-primary text-inverted shadow-sm' => $timeframe === $tf,
                                'text-muted hover:text-base' => $timeframe !== $tf,
                            ])
                        >{{ __('virtpanel::virtpanel.timeframe_' . $tf) }}</button>
                    @endforeach
                </div>
            </div>
        </x-virtpanel::card>

        @if($graphError)
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-warning/20 bg-warning/5 px-4 py-3 text-sm text-warning">
                <x-ri-error-warning-line class="size-5 shrink-0" />
                <span class="flex-1">{{ $graphError }}</span>
                <button
                    type="button"
                    wire:click="loadData"
                    x-on:click="loading = true"
                    class="font-semibold underline underline-offset-2 transition-opacity duration-150 hover:opacity-80"
                >{{ __('virtpanel::virtpanel.retry') }}</button>
            </div>
        @endif

        <div wire:ignore>
            <div class="relative">
                <div class="grid gap-6 xl:grid-cols-2">
                    @foreach($chartCards as $card)
                        <x-virtpanel::card>
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="pve-section-header">
                                    <x-dynamic-component :component="$card['icon']" class="size-4" />
                                    {{ $card['title'] }}
                                </h3>
                                <span class="text-xs font-medium text-muted" data-graph-latest="{{ $card['key'] }}">—</span>
                            </div>
                            <div class="relative mt-5 h-64">
                                <div data-chart="{{ $card['key'] }}" class="absolute inset-0"></div>
                                <div x-show="loading" x-cloak class="absolute inset-0 z-10 flex flex-col rounded-xl bg-background-secondary/70 p-4">
                                    <div class="flex flex-1 items-center justify-center">
                                        <x-ri-loader-5-fill class="size-6 animate-spin text-muted" />
                                    </div>
                                    <div class="h-2 w-full animate-pulse rounded bg-background"></div>
                                    <div class="h-2 w-2/3 animate-pulse rounded bg-background"></div>
                                </div>
                            </div>
                        </x-virtpanel::card>
                    @endforeach
                </div>

                <div
                    x-show="empty && !loading"
                    x-cloak
                    class="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 rounded-xl border border-base/5 bg-background-secondary/95 p-8 text-center"
                >
                    <x-ri-pulse-line class="size-10 text-muted" />
                    <p class="font-medium">{{ __('virtpanel::virtpanel.graphs_empty') }}</p>
                    <p class="max-w-sm text-sm text-muted">{{ __('virtpanel::virtpanel.graphs_empty_hint') }}</p>
                </div>
            </div>
        </div>
    </div>

    @script
        <script>
            Alpine.data('pveGraphs', () => ({
                loading: @js($server->status === 'active' && !$graphError),
                empty: false,

                onState(detail) {
                    this.loading = detail.loading;
                    this.empty = detail.empty;
                },
            }));

            const chartEls = {
                cpu: document.querySelector('[data-chart="cpu"]'),
                mem: document.querySelector('[data-chart="mem"]'),
                net: document.querySelector('[data-chart="net"]'),
                disk: document.querySelector('[data-chart="disk"]'),
            };

            const labels = {
                cpu: @js(__('virtpanel::virtpanel.graphs_cpu_title')),
                mem: @js(__('virtpanel::virtpanel.graphs_mem_title')),
                netIn: @js(__('virtpanel::virtpanel.graphs_net_in')),
                netOut: @js(__('virtpanel::virtpanel.graphs_net_out')),
                diskRead: @js(__('virtpanel::virtpanel.graphs_disk_read')),
                diskWrite: @js(__('virtpanel::virtpanel.graphs_disk_write')),
                empty: @js(__('virtpanel::virtpanel.graphs_empty')),
                inShort: @js(__('virtpanel::virtpanel.graphs_in_short')),
                outShort: @js(__('virtpanel::virtpanel.graphs_out_short')),
                readShort: @js(__('virtpanel::virtpanel.graphs_read_short')),
                writeShort: @js(__('virtpanel::virtpanel.graphs_write_short')),
            };

            let charts = {};
            let built = false;
            let pending = null;

            const cssVar = (name) => getComputedStyle(document.body).getPropertyValue(name).trim();
            const hsl = (name, fallback) => {
                const value = cssVar(name);
                return value ? `hsl(${value})` : fallback;
            };

            function palette() {
                return {
                    dark: document.body.classList.contains('dark'),
                    primary: hsl('--color-primary', '#4f7cff'),
                    muted: (cssVar('--color-base') ? `hsl(${cssVar('--color-base')} / .6)` : '#8b8b8b'),
                    neutral: (cssVar('--color-base') ? `hsl(${cssVar('--color-base')} / .12)` : '#8b8b8b33'),
                    success: hsl('--color-success', '#22c55e'),
                    warning: hsl('--color-warning', '#f59e0b'),
                    info: hsl('--color-info', '#3b82f6'),
                };
            }

            function humanBytes(value, suffix = '') {
                if (value === null || value === undefined || isNaN(value)) return '—';
                const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
                let i = 0;
                value = Math.abs(Number(value));
                while (value >= 1024 && i < units.length - 1) {
                    value /= 1024;
                    i++;
                }
                return (value >= 100 ? Math.round(value) : Math.round(value * 10) / 10) + ' ' + units[i] + suffix;
            }

            function baseOptions(p, overrides) {
                return Object.assign({
                    chart: {
                        type: 'area',
                        height: '100%',
                        width: '100%',
                        toolbar: { show: false },
                        zoom: { enabled: false },
                        animations: { enabled: true, speed: 300 },
                        background: 'transparent',
                        fontFamily: 'inherit',
                    },
                    theme: { mode: p.dark ? 'dark' : 'light' },
                    dataLabels: { enabled: false },
                    stroke: { curve: 'smooth', width: 2 },
                    fill: { type: 'gradient', gradient: { shadeIntensity: 0, opacityFrom: 0.25, opacityTo: 0.02 } },
                    xaxis: {
                        type: 'datetime',
                        labels: { style: { colors: p.muted }, datetimeUTC: false },
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        tooltip: { enabled: false },
                    },
                    grid: { borderColor: p.neutral, strokeDashArray: 4, padding: { left: 8, right: 8 } },
                    tooltip: {
                        theme: p.dark ? 'dark' : 'light',
                        x: { format: 'dd MMM HH:mm' },
                    },
                    legend: { show: false },
                    noData: { text: labels.empty, style: { color: p.muted } },
                }, overrides);
            }

            function percentY(p) {
                return {
                    min: 0,
                    max: 100,
                    tickAmount: 4,
                    labels: { formatter: (v) => Math.round(v) + '%', style: { colors: p.muted } },
                };
            }

            function rateY(p) {
                return {
                    labels: { formatter: (v) => humanBytes(v, '/s'), style: { colors: p.muted } },
                };
            }

            function rateTooltip(p) {
                return {
                    theme: p.dark ? 'dark' : 'light',
                    x: { format: 'dd MMM HH:mm' },
                    y: { formatter: (v) => (v === null || v === undefined) ? '—' : humanBytes(v, '/s') },
                };
            }

            function legend(p) {
                return {
                    show: true,
                    position: 'top',
                    horizontalAlign: 'right',
                    labels: { colors: p.muted },
                    markers: { width: 8, height: 8, radius: 12 },
                    itemMargin: { horizontal: 8 },
                };
            }

            function buildCharts(data) {
                const p = palette();

                charts.cpu = new ApexCharts(chartEls.cpu, baseOptions(p, {
                    series: [{ name: labels.cpu, data: data?.cpu || [] }],
                    colors: [p.primary],
                    yaxis: percentY(p),
                    tooltip: {
                        theme: p.dark ? 'dark' : 'light',
                        x: { format: 'dd MMM HH:mm' },
                        y: { formatter: (v) => (v === null || v === undefined) ? '—' : v.toFixed(1) + '%' },
                    },
                }));

                charts.mem = new ApexCharts(chartEls.mem, baseOptions(p, {
                    series: [{ name: labels.mem, data: data?.mem || [] }],
                    colors: [p.info],
                    yaxis: percentY(p),
                    tooltip: {
                        theme: p.dark ? 'dark' : 'light',
                        x: { format: 'dd MMM HH:mm' },
                        y: { formatter: (v) => (v === null || v === undefined) ? '—' : v.toFixed(1) + '%' },
                    },
                }));

                charts.net = new ApexCharts(chartEls.net, baseOptions(p, {
                    series: [
                        { name: labels.netIn, data: data?.netin || [] },
                        { name: labels.netOut, data: data?.netout || [] },
                    ],
                    colors: [p.success, p.info],
                    yaxis: rateY(p),
                    tooltip: rateTooltip(p),
                    legend: legend(p),
                }));

                charts.disk = new ApexCharts(chartEls.disk, baseOptions(p, {
                    series: [
                        { name: labels.diskRead, data: data?.diskread || [] },
                        { name: labels.diskWrite, data: data?.diskwrite || [] },
                    ],
                    colors: [p.primary, p.warning],
                    yaxis: rateY(p),
                    tooltip: rateTooltip(p),
                    legend: legend(p),
                }));

                Object.values(charts).forEach((chart) => chart.render());
                built = true;
            }

            function updateCharts(data) {
                charts.cpu.updateSeries([{ data: data?.cpu || [] }]);
                charts.mem.updateSeries([{ data: data?.mem || [] }]);
                charts.net.updateSeries([{ data: data?.netin || [] }, { data: data?.netout || [] }]);
                charts.disk.updateSeries([{ data: data?.diskread || [] }, { data: data?.diskwrite || [] }]);
            }

            function applyTheme() {
                if (!built) return;
                const p = palette();
                const options = {
                    theme: { mode: p.dark ? 'dark' : 'light' },
                    xaxis: { labels: { style: { colors: p.muted } } },
                    yaxis: { labels: { style: { colors: p.muted } } },
                    grid: { borderColor: p.neutral },
                    tooltip: { theme: p.dark ? 'dark' : 'light' },
                    legend: { labels: { colors: p.muted } },
                    noData: { style: { color: p.muted } },
                };
                Object.values(charts).forEach((chart) => chart.updateOptions(options, false, false));
            }

            function updateLatest(data) {
                const last = (arr) => {
                    const points = (arr || []).filter((point) => point && point[1] !== null);
                    return points.length ? points[points.length - 1][1] : null;
                };
                const setText = (key, value) => {
                    const el = document.querySelector(`[data-graph-latest="${key}"]`);
                    if (el) el.textContent = value;
                };
                const pct = (v) => (v === null ? '—' : Math.round(v) + '%');

                setText('cpu', pct(last(data?.cpu)));
                setText('mem', pct(last(data?.mem)));
                setText('net', labels.inShort + ' ' + humanBytes(last(data?.netin), '/s') + ' · ' + labels.outShort + ' ' + humanBytes(last(data?.netout), '/s'));
                setText('disk', labels.readShort + ' ' + humanBytes(last(data?.diskread), '/s') + ' · ' + labels.writeShort + ' ' + humanBytes(last(data?.diskwrite), '/s'));
            }

            function emitState(loading, empty) {
                window.dispatchEvent(new CustomEvent('pve-graphs-state', { detail: { loading, empty } }));
            }

            function renderAll(data) {
                pending = data;

                if (!window.ApexCharts) {
                    emitState(false, true);
                    return;
                }

                const hasData = ['cpu', 'mem', 'netin', 'netout', 'diskread', 'diskwrite']
                    .some((key) => (data?.[key] || []).some((point) => point && point[1] !== null));

                if (!built) {
                    buildCharts(data);
                } else {
                    updateCharts(data);
                }

                updateLatest(data);
                emitState(false, !hasData);
            }

            $wire.on('virtpanel:graphs-data', ({ data }) => renderAll(data));

            window.addEventListener('load', () => {
                if (pending && !built) renderAll(pending);
            });

            new MutationObserver(() => applyTheme()).observe(document.body, { attributes: true, attributeFilter: ['class'] });

            if ($wire.graphData && $wire.graphData.cpu) {
                renderAll($wire.graphData);
            } else {
                emitState(false, true);
            }
        </script>
    @endscript
</x-virtpanel::layout>
