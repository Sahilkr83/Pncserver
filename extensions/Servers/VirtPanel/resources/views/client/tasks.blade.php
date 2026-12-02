<x-virtpanel::layout :server="$server" :service="$service">
    @if(!$taskLogEnabled)
        <div class="rounded-2xl border border-base/5 bg-background-secondary flex flex-col items-center gap-3 p-10 text-center">
            <div class="flex size-14 items-center justify-center rounded-xl bg-base/5 text-muted">
                <x-ri-file-list-line class="size-7" />
            </div>
            <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::virtpanel.tasks_disabled_title') }}</h2>
            <p class="max-w-md text-sm text-muted">{{ __('virtpanel::virtpanel.tasks_disabled_body') }}</p>
        </div>
    @else
        @php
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

            $taskIcon = function (string $type): string {
                return match (true) {
                    str_starts_with($type, 'power:') => 'ri-flashlight-line',
                    str_starts_with($type, 'snapshot:') => 'ri-camera-line',
                    $type === 'clone' => 'ri-instance-line',
                    $type === 'vzdump' => 'ri-save-line',
                    $type === 'qmrestore' => 'ri-arrow-go-back-line',
                    $type === 'resize' => 'ri-expand-up-down-line',
                    default => 'ri-file-list-line',
                };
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
        @endphp

        <x-virtpanel::card>
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3" wire:poll.5s.visible="syncRunning">
                <div class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <x-ri-history-line class="size-4.5" />
                    </span>
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::virtpanel.task_log') }}</h3>
                </div>
                @if($this->hasRunning)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-info/10 px-3 py-1 text-xs font-semibold text-info">
                        <x-ri-loader-5-fill class="size-3 animate-spin" />
                        {{ __('virtpanel::virtpanel.syncing') }}
                    </span>
                @endif
            </div>

            @if($tasks->isEmpty())
                <div class="flex flex-col items-center gap-3 px-6 py-12 text-center">
                    <div class="flex size-14 items-center justify-center rounded-xl bg-base/5 text-muted">
                        <x-ri-file-list-line class="size-7" />
                    </div>
                    <h3 class="font-semibold text-base">{{ __('virtpanel::virtpanel.no_tasks_title') }}</h3>
                    <p class="max-w-md text-sm text-muted">{{ __('virtpanel::virtpanel.no_tasks_body') }}</p>
                </div>
            @else
                <div class="overflow-hidden rounded-xl border border-base/5">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-base/5 bg-base/5 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th class="px-6 py-3">{{ __('virtpanel::virtpanel.task_type') }}</th>
                                    <th class="px-3 py-3">{{ __('virtpanel::virtpanel.task_status') }}</th>
                                    <th class="px-3 py-3">{{ __('virtpanel::virtpanel.task_started') }}</th>
                                    <th class="px-3 py-3">{{ __('virtpanel::virtpanel.task_duration') }}</th>
                                    <th class="px-6 py-3"><span class="sr-only">{{ __('virtpanel::virtpanel.error_details') }}</span></th>
                                </tr>
                            </thead>
                            @foreach($tasks as $task)
                                <tbody class="divide-y divide-base/5" x-data="{ open: false }">
                                    <tr class="transition-colors duration-150 hover:bg-base/5">
                                        <td class="px-6 py-3.5">
                                            <span class="flex items-center gap-2.5">
                                                <span @class([
                                                    'flex size-8 shrink-0 items-center justify-center rounded-lg',
                                                    'bg-info/10 text-info' => $task->status === 'running',
                                                    'bg-base/5 text-muted' => $task->status !== 'running',
                                                ])>
                                                    <x-dynamic-component :component="$taskIcon($task->type)" class="size-4" />
                                                </span>
                                                <span class="min-w-0">
                                                    <span class="block truncate font-medium text-base">{{ $taskLabel($task->type) }}</span>
                                                    @if(!str_starts_with($task->upid, 'inline:'))
                                                        <span class="block truncate font-mono text-xs text-muted" title="{{ $task->upid }}">{{ \Illuminate\Support\Str::limit($task->upid, 42) }}</span>
                                                    @endif
                                                </span>
                                            </span>
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <span @class([
                                                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
                                                'bg-info/10 text-info' => $task->status === 'running',
                                                'bg-success/10 text-success' => $task->status === 'success',
                                                'bg-error/10 text-error' => $task->status === 'failed',
                                            ])>
                                                @if($task->status === 'running')
                                                    <x-ri-loader-5-fill class="size-3 animate-spin" />
                                                @elseif($task->status === 'success')
                                                    <x-ri-check-line class="size-3" />
                                                @else
                                                    <x-ri-error-warning-line class="size-3" />
                                                @endif
                                                {{ __('virtpanel::virtpanel.task_status_' . $task->status) }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-muted">
                                            <span title="{{ ($task->started_at ?? $task->created_at)?->format('Y-m-d H:i:s') }}">
                                                {{ ($task->started_at ?? $task->created_at)?->diffForHumans() }}
                                            </span>
                                            @if($task->actor && (int) $task->actor_user_id !== (int) $service->user_id)
                                                <span class="block text-xs">{{ __('virtpanel::virtpanel.task_by', ['name' => $task->actor->name ?: $task->actor->email]) }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3.5 text-muted">{{ $taskDuration($task) }}</td>
                                        <td class="px-6 py-3.5 text-right">
                                            @if($task->status === 'failed' && $task->error)
                                                <button
                                                    type="button"
                                                    x-on:click="open = !open"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-error transition-opacity duration-150 hover:opacity-75"
                                                >
                                                    {{ __('virtpanel::virtpanel.error_details') }}
                                                    <x-ri-arrow-down-s-line class="size-4 transition-transform duration-200" x-bind:class="open ? 'rotate-180' : ''" />
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                    @if($task->status === 'failed' && $task->error)
                                        <tr x-show="open" x-cloak class="bg-base/[0.02]">
                                            <td colspan="5" class="px-6 py-3.5">
                                                <div class="flex items-start gap-2 rounded-lg border border-error/20 bg-error/5 px-4 py-3 text-sm text-error">
                                                    <x-ri-error-warning-line class="mt-0.5 size-4 shrink-0" />
                                                    <span class="break-words font-mono text-xs leading-relaxed">{{ $task->error }}</span>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            @endforeach
                        </table>
                    </div>

                    <div class="border-t border-base/5 p-4">
                        {{ $tasks->links() }}
                    </div>
                </div>
            @endif
        </x-virtpanel::card>
    @endif
</x-virtpanel::layout>
