<x-virtpanel::layout :server="$server" :service="$service">
    @php
        $fmtBytes = function (?int $bytes): string {
            $bytes = max(0, (int) $bytes);
            $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
            $power = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;
            $power = min($power, count($units) - 1);

            return round($bytes / (1024 ** $power), 1) . ' ' . $units[$power];
        };

        $fmtUptime = function (int $seconds): string {
            if ($seconds <= 0) {
                return '—';
            }
            $days = intdiv($seconds, 86400);
            $hours = intdiv($seconds % 86400, 3600);
            $minutes = intdiv($seconds % 3600, 60);
            $secs = $seconds % 60;

            return $days . 'd ' . $hours . 'h ' . $minutes . 'm ' . str_pad((string) $secs, 2, '0', STR_PAD_LEFT) . 's';
        };

        // Uptime as of right now: the snapshot plus the time since it was taken. A small Alpine
        // counter then keeps it ticking every second without asking Proxmox again.
        $uptimeNow = $this->uptime + ($statusFetchedAt ? max(0, now()->timestamp - \Carbon\Carbon::parse($statusFetchedAt)->timestamp) : 0);

        $taskLabel = function (string $type): string {
            if (str_starts_with($type, 'power:')) {
                return __('virtpanel::virtpanel.action_' . \Illuminate\Support\Str::after($type, 'power:'));
            }
            if (str_starts_with($type, 'inline:')) {
                return ucfirst(\Illuminate\Support\Str::after($type, 'inline:'));
            }
            if (str_starts_with($type, 'snapshot:')) {
                return __('virtpanel::virtpanel.task_snapshot', ['name' => \Illuminate\Support\Str::after($type, 'snapshot:')]);
            }

            $key = 'virtpanel::virtpanel.task_types.' . $type;

            return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : ucfirst($type);
        };

        $taskDuration = function ($task): string {
            if (!$task->started_at || !$task->finished_at) {
                return '—';
            }
            $seconds = (int) $task->finished_at->diffInSeconds($task->started_at);
            if ($seconds < 60) {
                return $seconds . 's';
            }
            if ($seconds < 3600) {
                return intdiv($seconds, 60) . 'm ' . ($seconds % 60) . 's';
            }

            return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
        };

        $memPercent = $this->memTotal > 0 ? round($this->memUsed / $this->memTotal * 100, 1) : 0.0;
        $diskPercent = $this->diskTotal > 0 ? round($this->diskUsed / $this->diskTotal * 100, 1) : 0.0;

        $usageBars = [
            [
                'label' => __('virtpanel::virtpanel.cpu_usage'),
                'icon' => 'ri-cpu-line',
                'percent' => $this->cpuPercent,
                'detail' => number_format($this->cpuPercent, 1) . '%',
                'color' => $this->cpuPercent >= 85 ? 'bg-error' : ($this->cpuPercent >= 60 ? 'bg-warning' : 'bg-success'),
                'sparkline_key' => 'cpu',
                'sparkline_color' => 'hsl(var(--color-primary))',
            ],
            [
                'label' => __('virtpanel::virtpanel.memory_usage'),
                'icon' => 'ri-database-2-line',
                'percent' => $memPercent,
                'detail' => $fmtBytes($this->memUsed) . ' / ' . $fmtBytes($this->memTotal),
                'color' => $memPercent >= 85 ? 'bg-error' : ($memPercent >= 60 ? 'bg-warning' : 'bg-success'),
                'sparkline_key' => 'mem',
                'sparkline_color' => 'hsl(var(--color-info))',
            ],
            [
                'label' => __('virtpanel::virtpanel.disk_usage'),
                'icon' => 'ri-hard-drive-2-line',
                'percent' => $diskPercent,
                'detail' => $this->diskKnown
                    ? $fmtBytes($this->diskUsed) . ' / ' . $fmtBytes($this->diskTotal)
                    : '— / ' . $fmtBytes($this->diskTotal) . ' · ' . __('virtpanel::virtpanel.disk_needs_agent'),
                'color' => $diskPercent >= 85 ? 'bg-error' : ($diskPercent >= 60 ? 'bg-warning' : 'bg-success'),
                'sparkline_key' => null,
                'sparkline_color' => null,
            ],
        ];

        $actions = [
            ['key' => 'start', 'icon' => 'ri-play-line', 'style' => 'success', 'disabled' => $this->vmStatus === 'running' || $this->locked],
            ['key' => 'shutdown', 'icon' => 'ri-shut-down-line', 'style' => 'neutral', 'disabled' => $this->vmStatus === 'stopped' || $this->locked],
            ['key' => 'reboot', 'icon' => 'ri-restart-line', 'style' => 'neutral', 'disabled' => $this->vmStatus === 'stopped' || $this->locked],
            ['key' => 'reset', 'icon' => 'ri-reset-left-line', 'style' => 'warning', 'disabled' => $this->vmStatus === 'stopped' || $this->locked],
            ['key' => 'stop', 'icon' => 'ri-stop-line', 'style' => 'error', 'disabled' => $this->vmStatus === 'stopped' || $this->locked],
        ];

        $buttonStyles = [
            'success' => 'bg-success text-white shadow-sm shadow-success/25 hover:bg-success/90 hover:shadow-md hover:shadow-success/20',
            'warning' => 'bg-warning text-white shadow-sm shadow-warning/25 hover:bg-warning/90 hover:shadow-md hover:shadow-warning/20',
            'error' => 'bg-error text-white shadow-sm shadow-error/25 hover:bg-error/90 hover:shadow-md hover:shadow-error/20',
            'neutral' => 'bg-base/10 text-base hover:bg-base/15 dark:text-white/90',
        ];

        $progressColor = function (float $pct): string {
            if ($pct >= 85) return 'bg-error';
            if ($pct >= 60) return 'bg-warning';
            return 'bg-success';
        };
    @endphp

    @php
        $powerClass = ['success' => 'vp-power-start', 'warning' => 'vp-power-reset', 'error' => 'vp-power-stop', 'neutral' => ''];
        $barClass = fn (float $pct): string => $pct >= 85 ? 'vp-bar-bad' : ($pct >= 60 ? 'vp-bar-warn' : 'vp-bar-ok');
    @endphp

    <div class="space-y-5" @if($this->transitioning) wire:poll.10s.visible="refreshStatus" @endif>
        {{-- Power actions + live status --}}
        <div class="vp-card">
            <div class="vp-actions">
                @foreach($actions as $action)
                    @if($this->powerFeatures[$action['key']])
                        <button
                            type="button"
                            x-on:click="vpConfirm({
                                title: @js(__('virtpanel::virtpanel.confirm_power_title', ['action' => __('virtpanel::virtpanel.action_' . $action['key'])])),
                                message: @js(__('virtpanel::virtpanel.confirm_power_body', ['action' => mb_strtolower(__('virtpanel::virtpanel.action_' . $action['key'])), 'hostname' => $server->hostname])),
                                confirmText: @js(__('virtpanel::virtpanel.action_' . $action['key'])),
                                cancelText: @js(__('virtpanel::virtpanel.cancel')),
                                callback: () => $wire.power(@js($action['key']))
                            })"
                            @disabled($action['disabled'])
                            wire:loading.attr="disabled"
                            wire:target="power"
                            class="vp-power {{ $powerClass[$action['style']] }} vp-power-{{ $action['key'] }}"
                        >
                            <x-dynamic-component :component="$action['icon']" />
                            {{ __('virtpanel::virtpanel.action_' . $action['key']) }}
                        </button>
                    @endif
                @endforeach
            </div>

            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:.5rem 1rem; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--vp-border); font-size:.8125rem; color:var(--vp-muted);">
                <x-virtpanel::status-badge :status="$this->vmStatus" :pulse="in_array($this->vmStatus, ['running']) || $this->transitioning">
                    {{ $this->vmStatus === 'running' ? __('virtpanel::virtpanel.status_running') : ucfirst($this->vmStatus) }}
                </x-virtpanel::status-badge>
                @if($this->transitioning)
                    <span style="display:inline-flex; align-items:center; gap:.4rem; font-weight:600; color:var(--vp-accent-text);">
                        <x-ri-loader-5-fill class="size-3.5 animate-spin" />
                        {{ __('virtpanel::virtpanel.working') }}
                    </span>
                @endif
                @if($agent)
                    <span style="display:inline-flex; align-items:center; gap:.4rem;" title="{{ __('virtpanel::virtpanel.agent_running') }}">
                        <x-ri-pulse-line class="size-3.5" />
                        {{ __('virtpanel::virtpanel.agent_badge') }}
                    </span>
                @endif
                @if($this->vmStatus === 'running' && $this->uptime > 0)
                    {{-- wire:key = the snapshot value: a fresh Proxmox reading re-creates the counter with the new base --}}
                    <span wire:key="vp-uptime-{{ $this->uptime }}" style="display:inline-flex; align-items:center; gap:.4rem;">
                        <x-ri-time-line class="size-4" />
                        {{ __('virtpanel::virtpanel.uptime') }}
                        <b style="color:var(--vp-text); font-weight:600; font-variant-numeric:tabular-nums;"
                           x-data="{
                               base: {{ (int) $uptimeNow }},
                               t0: Date.now(),
                               now: {{ (int) $uptimeNow }},
                               timer: null,
                               init() { this.timer = setInterval(() => { this.now = this.base + Math.floor((Date.now() - this.t0) / 1000); }, 1000); },
                               destroy() { clearInterval(this.timer); },
                               fmt(n) {
                                   const d = Math.floor(n / 86400), h = Math.floor((n % 86400) / 3600), m = Math.floor((n % 3600) / 60), s = n % 60;
                                   return d + 'd ' + h + 'h ' + m + 'm ' + String(s).padStart(2, '0') + 's';
                               }
                           }"
                           x-text="fmt(now)">{{ $fmtUptime((int) $uptimeNow) }}</b>
                    </span>
                @endif
                @if($statusFetchedAt)
                    <span style="display:inline-flex; align-items:center; gap:.4rem;">
                        {{ __('virtpanel::virtpanel.updated') }}
                        <b style="color:var(--vp-text); font-weight:600;">{{ \Carbon\Carbon::parse($statusFetchedAt)->diffForHumans() }}</b>
                    </span>
                @endif
                <button
                    type="button"
                    wire:click="refreshStatus"
                    wire:loading.attr="disabled"
                    wire:target="refreshStatus"
                    class="vp-copy"
                    style="margin-left:auto;"
                    title="{{ __('virtpanel::virtpanel.refresh') }}"
                    aria-label="{{ __('virtpanel::virtpanel.refresh') }}"
                >
                    <x-ri-refresh-line wire:loading.remove wire:target="refreshStatus" />
                    <x-ri-loader-5-fill class="animate-spin" wire:loading wire:target="refreshStatus" />
                </button>
            </div>

            @if($statusError)
                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:.75rem; margin-top:1rem; padding:.75rem 1rem; border-radius:.75rem; background:var(--vp-warn-soft); color:var(--vp-warn-text); font-size:.875rem;">
                    <x-ri-error-warning-line class="size-5 shrink-0" />
                    <span style="flex:1;">{{ __('virtpanel::virtpanel.live_unavailable') }}</span>
                    <button type="button" wire:click="refreshStatus" style="font-weight:600; text-decoration:underline;">
                        {{ __('virtpanel::virtpanel.retry') }}
                    </button>
                </div>
            @endif
        </div>

        {{-- Connection info — live guest IPs when the agent reports them, the local assignment snapshot otherwise --}}
        @php
            $livePrimary = collect($this->guestIps)->first(fn ($ip) => ($ip['type'] ?? '') === 'ipv4')['address']
                ?? collect($this->guestIps)->first(fn ($ip) => ($ip['type'] ?? '') === 'ipv6')['address'] ?? null;
        @endphp
        <div class="vp-tiles">
            <x-virtpanel::copy-field
                icon="ri-terminal-box-line"
                :label="'SSH'"
                :value="'ssh ' . $server->username . '@' . ($livePrimary ?? $server->primaryIpv4() ?? $server->primaryIpv6() ?? '')"
            />
            <x-virtpanel::copy-field
                icon="ri-server-line"
                :label="__('virtpanel::virtpanel.primary_ip')"
                :value="$livePrimary ?? $server->primaryIpv4() ?? $server->primaryIpv6() ?? '—'"
            />
            <x-virtpanel::copy-field
                icon="ri-computer-line"
                :label="__('virtpanel::virtpanel.hostname')"
                :value="$server->hostname"
            />
        </div>

        {{-- Resource usage + IP addresses --}}
        <div class="vp-split">
            <x-virtpanel::card :title="__('virtpanel::virtpanel.resource_usage')" icon="ri-line-chart-line">
                <div class="space-y-5">
                    @foreach($usageBars as $bar)
                        <div style="display:flex; align-items:center; gap:1rem;">
                            <span class="vp-tile" style="background:var(--vp-surface-2); color:var(--vp-text);">
                                <x-dynamic-component :component="$bar['icon']" />
                            </span>
                            <div style="min-width:0; flex:1;">
                                <div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:.25rem .75rem; margin-bottom:.5rem;">
                                    <span style="font-size:.9375rem; font-weight:600; color:var(--vp-text);">{{ $bar['label'] }}</span>
                                    <span style="font-size:.8125rem; color:var(--vp-muted);">{{ $bar['detail'] }}</span>
                                </div>
                                <div class="vp-bar">
                                    <div
                                        class="pve-progress-fill {{ $barClass((float) $bar['percent']) }}"
                                        style="width: {{ min(100, max(0, $bar['percent'])) }}%"
                                        role="progressbar"
                                        aria-label="{{ $bar['label'] }}"
                                        aria-valuenow="{{ min(100, max(0, $bar['percent'])) }}"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    ></div>
                                </div>
                            </div>
                            @if(!empty($this->sparklineData[$bar['sparkline_key'] ?? '']))
                                <div class="hidden w-28 shrink-0 md:block" x-data="pveSparkline(@js($this->sparklineData[$bar['sparkline_key']]), @js($bar['sparkline_color']))" wire:ignore>
                                    <div x-ref="chart" class="h-10 w-full"></div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-virtpanel::card>

            <div class="vp-card" x-data="{ selected: [] }">
                @php $rotationPendingIds = $server->ipAddresses->filter(fn ($ip) => $ip->rotationRequests->where('status', 'pending')->isNotEmpty())->pluck('id')->all(); @endphp

                <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:1rem;">
                    <span class="vp-tile"><x-ri-global-line /></span>
                    <a
                        :href="selected.length ? '{{ route('virtpanel.settings', $service) }}?rotate=' + selected.join(',') : '#'"
                        :class="selected.length ? '' : 'pointer-events-none opacity-40'"
                        wire:navigate
                        class="vp-btn-outline"
                    >
                        <x-ri-refresh-line />
                        {{ __('virtpanel::manage.rotation_request_button') }}
                    </a>
                </div>
                <p style="margin-bottom:.75rem; font-size:.75rem; color:var(--vp-muted);">{{ __('virtpanel::manage.rotation_select_hint') }}</p>

                <div class="space-y-2.5">
                    @forelse($server->ipAddresses as $ip)
                        <div class="vp-row" x-data="{ copied: false }">
                            <div style="display:flex; min-width:0; align-items:center; gap:.6rem;">
                                <input
                                    type="checkbox"
                                    value="{{ $ip->id }}"
                                    x-model="selected"
                                    @if(in_array($ip->id, $rotationPendingIds)) disabled @endif
                                    aria-label="{{ $ip->address }}"
                                    class="size-4 shrink-0 rounded border-base/20 bg-background text-primary focus:ring-primary disabled:opacity-40"
                                />
                                <span class="vp-ipver">{{ $ip->isIpv6() ? 'V6' : 'V4' }}</span>
                                <span style="min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.875rem; font-weight:600; color:var(--vp-text);">{{ $ip->address }}</span>
                                @if(in_array($ip->id, $rotationPendingIds))
                                    <span style="font-size:.6875rem; font-weight:600; color:var(--vp-warn-text);">{{ __('virtpanel::manage.rotation_pending') }}</span>
                                @endif
                            </div>
                            <button
                                type="button"
                                class="vp-copy"
                                x-on:click="navigator.clipboard?.writeText(@js($ip->address)); copied = true; setTimeout(() => copied = false, 1500)"
                                title="{{ __('virtpanel::virtpanel.copy') }}"
                                aria-label="{{ __('virtpanel::virtpanel.copy') }}"
                            >
                                <x-ri-clipboard-line x-show="!copied" />
                                <x-ri-check-line x-show="copied" x-cloak style="color:var(--vp-ok);" />
                            </button>
                        </div>
                    @empty
                        <div style="padding:2rem 1rem; text-align:center; border:1px dashed var(--vp-border); border-radius:.75rem;">
                            <p style="font-size:.875rem; font-weight:600; color:var(--vp-text);">{{ __('virtpanel::virtpanel.no_ips_title') }}</p>
                            <p style="margin-top:.2rem; font-size:.75rem; color:var(--vp-muted);">{{ __('virtpanel::virtpanel.no_ips') }}</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Specifications --}}
        @php
            $settings = $service->product->settings->pluck('value', 'key');
            $cores = (int) ($settings['cores'] ?? 1);
            $sockets = (int) ($settings['sockets'] ?? 1);
            $totalVcpu = $cores * $sockets;
            $socketLabel = $sockets === 1 ? '1 Socket' : $sockets . ' Sockets';
        @endphp
        <x-virtpanel::card :title="__('virtpanel::virtpanel.specifications')" icon="ri-stack-line">
            <div class="vp-specs">
                <div class="vp-spec">
                    <x-ri-cpu-line />
                    <div><small>{{ __('virtpanel::virtpanel.total_vcpu') }}</small><strong>{{ $totalVcpu }} ({{ $socketLabel }})</strong></div>
                </div>
                <div class="vp-spec">
                    <x-ri-database-2-line />
                    <div><small>{{ __('virtpanel::virtpanel.memory') }}</small><strong>{{ $settings['memory'] ?? 0 }} MiB</strong></div>
                </div>
                <div class="vp-spec">
                    <x-ri-hard-drive-2-line />
                    <div><small>{{ __('virtpanel::virtpanel.disk') }}</small><strong>{{ $settings['disk'] ?? 0 }} GiB</strong></div>
                </div>
            </div>
            <div class="vp-extra">
                <div><small>{{ __('virtpanel::virtpanel.cpu_model') }}</small><b title="{{ $settings['cpu'] ?? 'x86-64-v2-AES' }}">{{ $settings['cpu'] ?? 'x86-64-v2-AES' }}</b></div>
                <div><small>{{ __('virtpanel::virtpanel.os_template') }}</small><b title="{{ $server->template?->name ?? '—' }}">{{ $server->template?->name ?? '—' }}</b></div>
                <div><small>{{ __('virtpanel::virtpanel.node') }}</small><b>{{ $server->node }}</b></div>
                <div><small>{{ __('virtpanel::virtpanel.cluster') }}</small><b title="{{ $server->cluster->name }}">{{ $server->cluster->name }}</b></div>
                <div><small>NIC / Rate</small><b>{{ $settings['nic_model'] ?? 'virtio' }} / {{ ((int) ($settings['ratelimit'] ?? 0)) > 0 ? $settings['ratelimit'] . 'MB/s' : 'Unlimited' }}</b></div>
            </div>
        </x-virtpanel::card>

        {{-- Recent tasks --}}
        <x-virtpanel::card :title="__('virtpanel::virtpanel.recent_tasks')" icon="ri-history-line"
            :action="'<a href=\'' . route('virtpanel.tasks', $service) . '\' wire:navigate style=\'font-size:.875rem; font-weight:600; color:var(--vp-accent-text);\'>' . e(__('virtpanel::virtpanel.view_all_tasks')) . '</a>'">
            <div style="overflow:hidden; border:1px solid var(--vp-border); border-radius:.75rem;">
                @forelse($this->recentTasks as $task)
                    <div style="display:flex; align-items:center; gap:1rem; padding:.85rem 1rem; @if(!$loop->last) border-bottom:1px solid var(--vp-border); @endif">
                        <span class="relative flex size-2 shrink-0">
                            @if($task->status === 'running')
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-info opacity-60"></span>
                            @endif
                            <span @class([
                                'relative inline-flex size-2 rounded-full',
                                'bg-info' => $task->status === 'running',
                                'bg-success' => $task->status === 'success',
                                'bg-error' => $task->status === 'failed',
                                'bg-muted' => !in_array($task->status, ['running', 'success', 'failed']),
                            ])></span>
                        </span>
                        <span style="flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.875rem; font-weight:600; color:var(--vp-text);">{{ $taskLabel($task->type) }}</span>
                        <span class="hidden sm:inline" style="font-size:.75rem; color:var(--vp-muted);">{{ $taskDuration($task) }}</span>
                        <span style="font-size:.75rem; color:var(--vp-muted);">{{ ($task->started_at ?? $task->created_at)?->diffForHumans() }}</span>
                        @if($task->status === 'failed' && $task->error)
                            <x-ri-error-warning-line class="size-4 shrink-0 text-error" title="{{ $task->error }}" />
                        @endif
                    </div>
                @empty
                    <div style="padding:2.25rem 1rem; text-align:center;">
                        <p style="font-size:.875rem; font-weight:600; color:var(--vp-text);">{{ __('virtpanel::virtpanel.no_tasks_title') }}</p>
                        <p style="margin-top:.2rem; font-size:.75rem; color:var(--vp-muted);">{{ __('virtpanel::virtpanel.no_tasks') }}</p>
                    </div>
                @endforelse
            </div>
        </x-virtpanel::card>
    </div>

    @script
        <script>
            Alpine.data('pveSparkline', (data, color) => ({
                chart: null,
                init() {
                    if (!data || data.length === 0 || typeof ApexCharts === 'undefined') {
                        return;
                    }

                    this.chart = new ApexCharts(this.$refs.chart, {
                        chart: {
                            type: 'area',
                            height: 40,
                            width: '100%',
                            sparkline: { enabled: true },
                            animations: { enabled: false },
                        },
                        stroke: { curve: 'smooth', width: 1.5 },
                        fill: {
                            type: 'gradient',
                            gradient: { opacityFrom: 0.3, opacityTo: 0.05 },
                        },
                        colors: [color],
                        series: [{ data: data }],
                        tooltip: { enabled: false },
                        xaxis: { type: 'datetime' },
                        yaxis: { min: 0, max: 100 },
                    });

                    this.chart.render();
                },
                destroy() {
                    this.chart?.destroy();
                },
            }));
        </script>
    @endscript
</x-virtpanel::layout>
