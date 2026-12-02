<x-proxmoxve::layout :server="$server" :service="$service">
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

            return ($days > 0 ? $days . 'd ' : '') . ($hours > 0 || $days > 0 ? $hours . 'h ' : '') . $minutes . 'm';
        };

        $taskLabel = function (string $type): string {
            if (str_starts_with($type, 'power:')) {
                return __('proxmoxve::proxmoxve.action_' . \Illuminate\Support\Str::after($type, 'power:'));
            }
            if (str_starts_with($type, 'inline:')) {
                return ucfirst(\Illuminate\Support\Str::after($type, 'inline:'));
            }
            if (str_starts_with($type, 'snapshot:')) {
                return __('proxmoxve::proxmoxve.task_snapshot', ['name' => \Illuminate\Support\Str::after($type, 'snapshot:')]);
            }

            $key = 'proxmoxve::proxmoxve.task_types.' . $type;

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
                'label' => __('proxmoxve::proxmoxve.cpu_usage'),
                'icon' => 'ri-cpu-line',
                'percent' => $this->cpuPercent,
                'detail' => number_format($this->cpuPercent, 1) . '%',
                'color' => $this->cpuPercent >= 85 ? 'bg-error' : ($this->cpuPercent >= 60 ? 'bg-warning' : 'bg-success'),
                'sparkline_key' => 'cpu',
                'sparkline_color' => 'hsl(var(--color-primary))',
            ],
            [
                'label' => __('proxmoxve::proxmoxve.memory_usage'),
                'icon' => 'ri-database-2-line',
                'percent' => $memPercent,
                'detail' => $fmtBytes($this->memUsed) . ' / ' . $fmtBytes($this->memTotal),
                'color' => $memPercent >= 85 ? 'bg-error' : ($memPercent >= 60 ? 'bg-warning' : 'bg-success'),
                'sparkline_key' => 'mem',
                'sparkline_color' => 'hsl(var(--color-info))',
            ],
            [
                'label' => __('proxmoxve::proxmoxve.disk_usage'),
                'icon' => 'ri-hard-drive-2-line',
                'percent' => $diskPercent,
                'detail' => $fmtBytes($this->diskUsed) . ' / ' . $fmtBytes($this->diskTotal),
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

    <div class="space-y-6" @if($this->transitioning) wire:poll.10s.visible="refreshStatus" @endif>
        {{-- Live status + power actions --}}
        <x-proxmoxve::card>
            <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex min-w-0 items-start gap-4">
                    <div class="hidden size-12 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary sm:flex">
                        <x-ri-pulse-line class="size-6" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('proxmoxve::proxmoxve.live_status') }}</h2>
                            <x-proxmoxve::status-badge :status="$this->vmStatus" :pulse="in_array($this->vmStatus, ['running']) || $this->transitioning">
                                {{ $this->vmStatus === 'running' ? __('proxmoxve::proxmoxve.status_running') : ucfirst($this->vmStatus) }}
                            </x-proxmoxve::status-badge>
                            @if($this->transitioning)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-info/10 px-3 py-1 text-xs font-semibold text-info">
                                    <x-ri-loader-5-fill class="size-3.5 animate-spin" />
                                    {{ __('proxmoxve::proxmoxve.working') }}
                                </span>
                            @endif
                            @if($agent)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-base/5 px-3 py-1 text-xs font-medium text-muted" title="{{ __('proxmoxve::proxmoxve.agent_running') }}">
                                    <x-ri-pulse-line class="size-3.5" />
                                    {{ __('proxmoxve::proxmoxve.agent_badge') }}
                                </span>
                            @endif
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-muted">
                            @if($this->vmStatus === 'running' && $this->uptime > 0)
                                <span class="inline-flex items-center gap-1.5">
                                    <x-ri-time-line class="size-4 opacity-70" />
                                    <span>{{ __('proxmoxve::proxmoxve.uptime') }}</span>
                                    <span class="font-medium text-base">{{ $fmtUptime($this->uptime) }}</span>
                                </span>
                            @endif
                            @if($statusFetchedAt)
                                <span class="inline-flex items-center gap-1.5">
                                    <x-ri-refresh-line class="size-4 opacity-70" />
                                    <span>{{ __('proxmoxve::proxmoxve.updated') }}</span>
                                    <span class="font-medium text-base">{{ \Carbon\Carbon::parse($statusFetchedAt)->diffForHumans() }}</span>
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @foreach($actions as $action)
                        @if($this->powerFeatures[$action['key']])
                            <button
                                type="button"
                                x-on:click="$store.confirmation.confirm({
                                    title: @js(__('proxmoxve::proxmoxve.confirm_power_title', ['action' => __('proxmoxve::proxmoxve.action_' . $action['key'])])),
                                    message: @js(__('proxmoxve::proxmoxve.confirm_power_body', ['action' => mb_strtolower(__('proxmoxve::proxmoxve.action_' . $action['key'])), 'hostname' => $server->hostname])),
                                    confirmText: @js(__('proxmoxve::proxmoxve.action_' . $action['key'])),
                                    cancelText: @js(__('proxmoxve::proxmoxve.cancel')),
                                    callback: () => $wire.power(@js($action['key']))
                                })"
                                @disabled($action['disabled'])
                                wire:loading.attr="disabled"
                                wire:target="power"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-40 active:scale-[0.98] {{ $buttonStyles[$action['style']] }}"
                            >
                                <x-dynamic-component :component="$action['icon']" class="size-4" />
                                {{ __('proxmoxve::proxmoxve.action_' . $action['key']) }}
                            </button>
                        @endif
                    @endforeach
                    <button
                        type="button"
                        wire:click="refreshStatus"
                        wire:loading.attr="disabled"
                        wire:target="refreshStatus"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-base/10 px-3 py-2 text-sm font-semibold text-muted transition-all duration-200 hover:bg-base/15 hover:text-base disabled:cursor-not-allowed disabled:opacity-40 active:scale-[0.98] dark:text-white/80 dark:hover:text-white"
                        title="{{ __('proxmoxve::proxmoxve.refresh') }}"
                    >
                        <x-ri-refresh-line class="size-4" wire:loading.remove wire:target="refreshStatus" />
                        <x-ri-loader-5-fill class="size-4 animate-spin" wire:loading wire:target="refreshStatus" />
                        <span class="hidden sm:inline">{{ __('proxmoxve::proxmoxve.refresh') }}</span>
                    </button>
                </div>
            </div>

            @if($statusError)
                <div class="mt-5 flex flex-wrap items-center gap-3 rounded-xl border border-warning/20 bg-warning/5 px-4 py-3 text-sm text-warning">
                    <x-ri-error-warning-line class="size-5 shrink-0" />
                    <span class="flex-1">{{ __('proxmoxve::proxmoxve.live_unavailable') }}</span>
                    <button type="button" wire:click="refreshStatus" class="font-semibold underline underline-offset-2 hover:opacity-80">
                        {{ __('proxmoxve::proxmoxve.retry') }}
                    </button>
                </div>
            @endif
        </x-proxmoxve::card>

        {{-- Connection info --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-proxmoxve::copy-field
                :label="'SSH'"
                :value="'ssh ' . $server->username . '@' . ($server->primaryIpv4() ?? $server->primaryIpv6() ?? '')"
            />
            <x-proxmoxve::copy-field
                :label="__('proxmoxve::proxmoxve.primary_ip')"
                :value="$server->primaryIpv4() ?? $server->primaryIpv6() ?? '—'"
            />
            <x-proxmoxve::copy-field
                :label="__('proxmoxve::proxmoxve.hostname')"
                :value="$server->hostname"
            />
        </div>

        {{-- Resource usage + IP addresses --}}
        <div class="grid gap-6 lg:grid-cols-3">
            <x-proxmoxve::card class="lg:col-span-2" :title="__('proxmoxve::proxmoxve.resource_usage')" icon="ri-pulse-line">
                <div class="space-y-5">
                    @foreach($usageBars as $bar)
                        <div class="flex items-start gap-4">
                            <div class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-base/[0.05] text-muted">
                                <x-dynamic-component :component="$bar['icon']" class="size-4.5" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                                    <span class="font-medium text-base dark:text-white/95">{{ $bar['label'] }}</span>
                                    <span class="font-mono text-sm text-muted">{{ $bar['detail'] }}</span>
                                </div>
                                <div class="h-3 overflow-hidden rounded-full bg-base/[0.08]">
                                    <div
                                        class="pve-progress-fill h-full rounded-full {{ $bar['color'] }} bg-gradient-to-r from-white/25 to-transparent shadow-[0_0_12px_-2px_currentColor]"
                                        style="width: {{ min(100, max(0, $bar['percent'])) }}%"
                                        role="progressbar"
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
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::proxmoxve.ip_addresses')" icon="ri-global-line">
                <div x-data="{ selected: [] }" class="space-y-3">
                    @php $rotationPendingIds = $server->ipAddresses->filter(fn ($ip) => $ip->rotationRequests->where('status', 'pending')->isNotEmpty())->pluck('id')->all(); @endphp

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-muted">{{ __('proxmoxve::manage.rotation_select_hint') }}</p>
                        <a
                            :href="selected.length ? '{{ route('proxmoxve.settings', $service) }}?rotate=' + selected.join(',') : '#'"
                            :class="selected.length ? '' : 'pointer-events-none opacity-40'"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-primary/90 active:scale-[0.98]"
                        >
                            <x-ri-refresh-line class="size-3.5" />
                            {{ __('proxmoxve::manage.rotation_request_button') }}
                        </a>
                    </div>

                    @forelse($server->ipAddresses as $ip)
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-base/[0.03] px-3.5 py-3 transition-colors hover:bg-base/[0.05]" x-data="{ copied: false }">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <input
                                    type="checkbox"
                                    value="{{ $ip->id }}"
                                    x-model="selected"
                                    @if(in_array($ip->id, $rotationPendingIds)) disabled @endif
                                    class="size-4 shrink-0 rounded border-base/20 bg-background text-primary focus:ring-primary disabled:opacity-40"
                                />
                                <span @class([
                                    'shrink-0 rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider',
                                    'bg-info/10 text-info' => $ip->isIpv4(),
                                    'bg-primary/10 text-primary' => $ip->isIpv6(),
                                ])>{{ $ip->isIpv6() ? 'v6' : 'v4' }}</span>
                                <span class="truncate font-mono text-sm text-base dark:text-white/95">{{ $ip->address }}</span>
                                @if(in_array($ip->id, $rotationPendingIds))
                                    <span class="text-[10px] font-semibold uppercase tracking-wider text-warning">{{ __('proxmoxve::manage.rotation_pending') }}</span>
                                @endif
                            </div>
                            <button
                                type="button"
                                class="shrink-0 rounded-lg p-1.5 text-muted transition-all hover:bg-base/10 hover:text-base"
                                x-on:click="navigator.clipboard?.writeText(@js($ip->address)); copied = true; setTimeout(() => copied = false, 1500)"
                                title="{{ __('proxmoxve::proxmoxve.copy') }}"
                            >
                                <x-ri-clipboard-line class="size-4" x-show="!copied" />
                                <x-ri-check-line class="size-4 text-success" x-show="copied" x-cloak />
                            </button>
                        </div>
                    @empty
                        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-8 text-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                                <x-ri-global-line class="size-6" />
                            </div>
                            <div>
                                <p class="text-sm font-medium text-base">{{ __('proxmoxve::proxmoxve.no_ips_title') }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ __('proxmoxve::proxmoxve.no_ips') }}</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </x-proxmoxve::card>
        </div>

        {{-- Specifications --}}
        @php
            $settings = $service->product->settings->pluck('value', 'key');
            $cores = (int) ($settings['cores'] ?? 1);
            $sockets = (int) ($settings['sockets'] ?? 1);
            $totalVcpu = $cores * $sockets;
            $socketLabel = $sockets === 1 ? '1 Socket' : $sockets . ' Sockets';
        @endphp
        <x-proxmoxve::card :title="__('proxmoxve::proxmoxve.specifications')" icon="ri-stack-line">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">Total vCPU</p>
                    <p class="mt-0.5 text-base font-semibold text-base dark:text-white/95">{{ $totalVcpu }} <span class="text-xs font-normal text-muted">({{ $socketLabel }})</span></p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ __('proxmoxve::proxmoxve.memory') }}</p>
                    <p class="mt-0.5 text-base font-semibold text-base dark:text-white/95">{{ $settings['memory'] ?? 0 }} <span class="text-xs font-normal text-muted">MiB</span></p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ __('proxmoxve::proxmoxve.disk') }}</p>
                    <p class="mt-0.5 text-base font-semibold text-base dark:text-white/95">{{ $settings['disk'] ?? 0 }} <span class="text-xs font-normal text-muted">GiB</span></p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">CPU Model</p>
                    <p class="mt-0.5 truncate text-sm font-semibold text-base dark:text-white/95" title="{{ $settings['cpu'] ?? 'x86-64-v2-AES' }}">{{ $settings['cpu'] ?? 'x86-64-v2-AES' }}</p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ __('proxmoxve::proxmoxve.os_template') }}</p>
                    <p class="mt-0.5 truncate text-sm font-semibold text-base dark:text-white/95" title="{{ $server->template?->name ?? '—' }}">{{ $server->template?->name ?? '—' }}</p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ __('proxmoxve::proxmoxve.node') }}</p>
                    <p class="mt-0.5 text-base font-semibold text-base dark:text-white/95">{{ $server->node }}</p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ __('proxmoxve::proxmoxve.cluster') }}</p>
                    <p class="mt-0.5 truncate text-sm font-semibold text-base dark:text-white/95" title="{{ $server->cluster->name }}">{{ $server->cluster->name }}</p>
                </div>
                <div class="rounded-xl bg-base/[0.03] p-3 text-center transition-all hover:bg-base/[0.05]">
                    <p class="text-[11px] uppercase tracking-wide text-muted">NIC / Rate</p>
                    <p class="mt-0.5 text-sm font-semibold text-base dark:text-white/95">{{ $settings['nic_model'] ?? 'virtio' }} <span class="text-xs font-normal text-muted">/ {{ ((int) ($settings['ratelimit'] ?? 0)) > 0 ? $settings['ratelimit'] . 'MB/s' : 'Unlimited' }}</span></p>
                </div>
            </div>
        </x-proxmoxve::card>

        {{-- Recent tasks --}}
        <x-proxmoxve::card :title="__('proxmoxve::proxmoxve.recent_tasks')" icon="ri-history-line"
            :action="'<a href=\'' . route('proxmoxve.tasks', $service) . '\' wire:navigate class=\'group inline-flex items-center gap-1 text-sm font-medium text-primary transition-colors hover:text-primary/80\'>' . __('proxmoxve::proxmoxve.view_all_tasks') . '<x-ri-arrow-right-line class=\'size-4 transition-transform group-hover:translate-x-0.5\' /></a>'">
            <div class="overflow-hidden rounded-xl border border-base/5">
                @forelse($this->recentTasks as $task)
                    <div class="flex items-center gap-4 px-4 py-3.5 transition-colors hover:bg-base/5 @if(!$loop->last) border-b border-base/5 @endif">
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
                        <span class="flex-1 truncate text-sm font-medium text-base">{{ $taskLabel($task->type) }}</span>
                        <span class="hidden text-xs text-muted sm:inline">{{ $taskDuration($task) }}</span>
                        <span class="text-xs text-muted">{{ ($task->started_at ?? $task->created_at)?->diffForHumans() }}</span>
                        @if($task->status === 'failed' && $task->error)
                            <x-ri-error-warning-line class="size-4 shrink-0 text-error" title="{{ $task->error }}" />
                        @endif
                    </div>
                @empty
                    <div class="flex flex-col items-center gap-3 px-4 py-10 text-center">
                        <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                            <x-ri-file-list-line class="size-6" />
                        </div>
                        <div>
                            <p class="text-sm font-medium text-base">{{ __('proxmoxve::proxmoxve.no_tasks_title') }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ __('proxmoxve::proxmoxve.no_tasks') }}</p>
                        </div>
                    </div>
                @endforelse
            </div>
        </x-proxmoxve::card>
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
</x-proxmoxve::layout>
