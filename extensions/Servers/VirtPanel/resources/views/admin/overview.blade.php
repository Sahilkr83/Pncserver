<x-filament-panels::page>
    @if (count($clusters) === 0)
        <x-filament::section>
            <div class="flex flex-col items-center gap-3 py-10 text-center opacity-75">
                <div class="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                    <x-ri-stack-line class="size-7" />
                </div>
                <div class="space-y-1">
                    <p class="text-base font-medium">No Proxmox VE clusters yet.</p>
                    <p class="text-sm">
                        Create your first cluster under
                        <a href="{{ \Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ClusterResource::getUrl('create') }}" class="fi-link fi-size-md fi-color-primary">VirtPanel &rarr; Clusters</a>
                        to get started.
                    </p>
                </div>
            </div>
        </x-filament::section>
    @else
        @if (count($stats) > 0)
            <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                @foreach ($stats as $stat)
                    @php
                        $tone = match ($stat['tone']) {
                            'success' => 'text-success-600 dark:text-success-400 bg-success/10',
                            'danger' => 'text-danger-600 dark:text-danger-400 bg-danger/10',
                            'warning' => 'text-warning-600 dark:text-warning-400 bg-warning/10',
                            'primary' => 'text-primary bg-primary/10',
                            default => 'text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-white/10',
                        };
                    @endphp
                    <a href="{{ $stat['url'] }}" class="group rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-primary/40 hover:shadow dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</span>
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg {{ $tone }}">
                                <x-filament::icon :icon="$stat['icon']" class="size-4" />
                            </span>
                        </div>
                        <div class="mt-2 text-2xl font-semibold tracking-tight">{{ $stat['value'] }}</div>
                        <div class="mt-0.5 min-h-4 text-xs text-gray-500 dark:text-gray-400">{{ $stat['hint'] }}</div>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($clusters as $cluster)
                <x-filament::section>
                    <x-slot name="heading">
                        <span class="inline-flex items-center gap-2">
                            <span
                                class="inline-block size-2.5 rounded-full {{ $cluster['reachable'] ? 'bg-success' : 'bg-error' }}"
                                title="{{ $cluster['reachable'] ? 'Reachable' : 'Unreachable' }}"
                            ></span>
                            <span>{{ $cluster['name'] }}</span>
                            @unless ($cluster['active'])
                                <span class="text-xs font-normal opacity-60">(inactive)</span>
                            @endunless
                        </span>
                    </x-slot>
                    <x-slot name="description">{{ $cluster['host'] }}</x-slot>

                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div class="rounded-xl bg-base-50 p-3 dark:bg-white/5">
                                <div class="text-xs opacity-60">Version</div>
                                <div class="font-medium">{{ $cluster['version'] ?? 'unknown' }}</div>
                            </div>
                            <div class="rounded-xl bg-base-50 p-3 dark:bg-white/5">
                                <div class="text-xs opacity-60">Nodes</div>
                                <div class="font-medium">{{ $cluster['nodes_online'] }} / {{ $cluster['nodes'] }} online</div>
                            </div>
                            <div class="rounded-xl bg-base-50 p-3 dark:bg-white/5">
                                <div class="text-xs opacity-60">Managed VMs</div>
                                <div class="font-medium">{{ $cluster['vms'] }}</div>
                            </div>
                            <div class="rounded-xl bg-base-50 p-3 dark:bg-white/5">
                                <div class="text-xs opacity-60">Last sync</div>
                                <div class="font-medium">{{ $cluster['last_sync']?->diffForHumans() ?? 'never' }}</div>
                            </div>
                            @if ($cluster['ovh'])
                                <div class="col-span-2 rounded-xl bg-base-50 p-3 dark:bg-white/5">
                                    <div class="text-xs opacity-60">OVH</div>
                                    <div class="font-medium">
                                        {{ $cluster['ovh']['accounts'] }} account(s) &middot; {{ $cluster['ovh']['nodes'] }} node(s)
                                        &middot; purchases today {{ $cluster['ovh']['purchases_today'] }}@if ($cluster['ovh']['purchases_cap'] > 0) / {{ $cluster['ovh']['purchases_cap'] }}@endif
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="space-y-2 text-sm">
                            <div>
                                <div class="mb-1 text-xs opacity-60">CPU</div>
                                {!! $cluster['cpu']['bar'] !!}
                            </div>
                            <div>
                                <div class="mb-1 text-xs opacity-60">Memory</div>
                                {!! $cluster['mem']['bar'] !!}
                            </div>
                            <div>
                                <div class="mb-1 text-xs opacity-60">Disk</div>
                                {!! $cluster['disk']['bar'] !!}
                            </div>
                        </div>

                        <div class="text-sm">
                            <a href="{{ $cluster['edit_url'] }}" class="fi-link fi-size-md fi-color-primary">Manage cluster &rarr;</a>
                        </div>
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            {{-- IP pool usage --}}
            <x-filament::section class="lg:col-span-2">
                <x-slot name="heading">IP Pool Usage</x-slot>
                <x-slot name="description">Free vs assigned addresses per cluster</x-slot>

                @if (empty($poolUsage))
                    <div class="py-6 text-center text-sm opacity-60">No IP pools configured yet.</div>
                @else
                    <div class="space-y-6">
                        @foreach ($poolUsage as $group)
                            <div>
                                <div class="mb-2 text-sm font-medium">{{ $group['name'] }}</div>
                                <div class="space-y-2">
                                    @foreach ($group['pools'] as $pool)
                                        <div class="flex items-center gap-3 text-sm">
                                            <a href="{{ $pool['edit_url'] }}" class="fi-link fi-color-primary w-40 truncate" title="{{ $pool['name'] }}">
                                                {{ $pool['name'] }}
                                            </a>
                                            <div class="flex-1">
                                                {!! $pool['bar'] !!}
                                            </div>
                                            <span class="w-16 text-right text-xs opacity-70">{{ $pool['free'] }} free</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>

            {{-- Recent tasks --}}
            <x-filament::section>
                <x-slot name="heading">Recent Tasks</x-slot>
                <x-slot name="description">Last 10 Proxmox operations</x-slot>

                @if (empty($recentTasks))
                    <div class="py-6 text-center text-sm opacity-60">No tasks recorded yet.</div>
                @else
                    <div class="divide-y divide-base/10">
                        @foreach ($recentTasks as $task)
                            <div class="flex items-start justify-between gap-3 py-3 text-sm">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-medium">{{ $task['type'] }}</div>
                                    <div class="truncate text-xs opacity-60">
                                        @if ($task['server_url'])
                                            <a href="{{ $task['server_url'] }}" class="fi-link">{{ $task['server'] }}</a>
                                        @else
                                            {{ $task['server'] }}
                                        @endif
                                        &middot; {{ $task['when'] }}
                                    </div>
                                    @if ($task['error'])
                                        <div class="mt-1 truncate text-xs text-danger-600 dark:text-danger-400" title="{{ $task['error'] }}">{{ $task['error'] }}</div>
                                    @endif
                                </div>
                                <span @class([
                                    'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide',
                                    'bg-success/10 text-success-600 dark:text-success-400' => $task['status'] === 'success',
                                    'bg-danger/10 text-danger-600 dark:text-danger-400' => $task['status'] === 'failed',
                                    'bg-warning/10 text-warning-600 dark:text-warning-400' => $task['status'] === 'running',
                                    'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-400' => !in_array($task['status'], ['success', 'failed', 'running']),
                                ])>
                                    {{ $task['status'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
