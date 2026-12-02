<x-proxmoxve::layout :server="$server" :service="$service">
    <div wire:init="load" class="space-y-6">

        @if(!$loaded)
            <div class="pve-card animate-pulse space-y-4">
                <div class="h-4 w-1/3 rounded bg-background"></div>
                <div class="h-3 w-full rounded-full bg-background"></div>
            </div>
            <div class="pve-card animate-pulse space-y-4">
                <div class="h-4 w-2/5 rounded bg-background"></div>
                <div class="h-3 w-3/5 rounded-full bg-background"></div>
                <div class="h-3 w-2/3 rounded-full bg-background"></div>
            </div>
        @else
            @if($loadError)
                <div class="flex flex-wrap items-center gap-3 rounded-xl border border-warning/20 bg-warning/5 px-4 py-3 text-sm text-warning">
                    <x-ri-error-warning-line class="size-5 shrink-0" />
                    <span class="flex-1">{{ $loadError }}</span>
                    <x-button.secondary wire:click="load" class="w-full sm:w-auto">
                        {{ __('proxmoxve::manage.retry') }}
                    </x-button.secondary>
                </div>
            @endif

            @php $pct = $quota > 0 ? min(100, (int) round(count($backups) / $quota * 100)) : 0; @endphp
            <x-proxmoxve::card :title="__('proxmoxve::manage.backups_usage_title')" icon="ri-safe-2-line">
                <div class="space-y-3">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-muted">{{ __('proxmoxve::manage.quota_used', ['used' => count($backups), 'max' => $quota]) }}</span>
                        <span class="font-semibold text-base">{{ $pct }}%</span>
                    </div>
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-base/10">
                        <div @class(['h-2.5 rounded-full transition-all duration-500', 'bg-primary' => $pct < 90, 'bg-error' => $pct >= 90]) style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            </x-proxmoxve::card>

            @if($activeTaskId)
                <x-proxmoxve::card>
                    <div class="flex items-center gap-3" wire:poll.2s="pollTask">
                        <x-ri-loader-5-line class="size-5 shrink-0 animate-spin text-primary" />
                        <div>
                            <p class="text-sm font-semibold text-base">
                                {{ $activeTaskType === 'qmrestore' ? __('proxmoxve::manage.backups_restore_running') : __('proxmoxve::manage.backups_create_running') }}
                            </p>
                            <p class="text-xs text-muted">{{ __('proxmoxve::manage.task_running_hint') }}</p>
                        </div>
                    </div>
                </x-proxmoxve::card>
            @endif

            <x-proxmoxve::card :title="__('proxmoxve::manage.backups_create_title')" icon="ri-add-line">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.select name="mode" :label="__('proxmoxve::manage.backups_mode')" wire:model.live="mode">
                        <option value="snapshot">{{ __('proxmoxve::manage.backups_mode_snapshot') }}</option>
                        <option value="suspend">{{ __('proxmoxve::manage.backups_mode_suspend') }}</option>
                        <option value="stop">{{ __('proxmoxve::manage.backups_mode_stop') }}</option>
                    </x-form.select>

                    <x-form.select name="compress" :label="__('proxmoxve::manage.backups_compression')" wire:model="compress">
                        <option value="zstd">{{ __('proxmoxve::manage.backups_compress_zstd') }}</option>
                        <option value="gzip">{{ __('proxmoxve::manage.backups_compress_gzip') }}</option>
                        <option value="lzo">{{ __('proxmoxve::manage.backups_compress_lzo') }}</option>
                        <option value="0">{{ __('proxmoxve::manage.backups_compress_none') }}</option>
                    </x-form.select>
                </div>

                <p class="mt-4 text-xs text-muted">
                    @if($mode === 'suspend')
                        {{ __('proxmoxve::manage.backups_mode_suspend_help') }}
                    @elseif($mode === 'stop')
                        {{ __('proxmoxve::manage.backups_mode_stop_help') }}
                    @else
                        {{ __('proxmoxve::manage.backups_mode_snapshot_help') }}
                    @endif
                </p>

                <x-form.input name="notes" :label="__('proxmoxve::manage.backups_notes')" wire:model="notes"
                              :placeholder="__('proxmoxve::manage.backups_notes_placeholder')" maxlength="255" />

                <div class="mt-5 flex flex-col justify-end gap-3 sm:flex-row sm:items-center">
                    @if(count($backups) >= $quota)
                        <p class="text-xs text-warning flex items-center gap-2">
                            <x-ri-error-warning-line class="size-4 shrink-0" />
                            {{ __('proxmoxve::manage.backups_quota_full') }}
                        </p>
                    @endif
                    <x-button.primary wire:click="createBackup" wire:loading.attr="disabled"
                                      :disabled="$activeTaskId !== null || count($backups) >= $quota" class="w-full sm:w-auto">
                        <x-ri-add-line class="size-4" />
                        {{ __('proxmoxve::manage.backups_create_button') }}
                    </x-button.primary>
                </div>
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::manage.backups_list_title')" icon="ri-download-cloud-2-line">
                <div class="space-y-3">
                    @forelse($backups as $backup)
                        <div class="flex flex-col gap-3 justify-between rounded-xl border border-base/5 p-4 md:flex-row md:items-center">
                            <div class="flex min-w-0 items-start gap-3">
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <x-ri-download-cloud-2-line class="size-5" />
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-base">{{ \Illuminate\Support\Str::afterLast($backup['volid'], '/') }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-2">
                                        <span class="text-xs text-muted">
                                            {{ \Carbon\Carbon::createFromTimestamp($backup['ctime'])->toDayDateTimeString() }}
                                        </span>
                                        <span class="rounded-md bg-base/5 px-2 py-0.5 text-xs font-semibold text-muted">
                                            {{ \Illuminate\Support\Number::fileSize($backup['size'], 1) }}
                                        </span>
                                        @if($backup['format'])
                                            <span class="rounded-md bg-info/10 px-2 py-0.5 text-xs font-semibold text-info">{{ $backup['format'] }}</span>
                                        @endif
                                        @if($backup['protected'])
                                            <span class="inline-flex items-center gap-1 rounded-md bg-warning/10 px-2 py-0.5 text-xs font-semibold text-warning">
                                                <x-ri-lock-line class="size-3" />
                                                {{ __('proxmoxve::manage.backups_protected') }}
                                            </span>
                                        @endif
                                    </div>
                                    @if($backup['notes'])
                                        <p class="mt-1 text-xs text-muted">{{ $backup['notes'] }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <x-button.secondary wire:click="confirmRestore(@js($backup['volid']))"
                                                    :disabled="$activeTaskId !== null" class="w-full sm:w-auto">
                                    <x-ri-arrow-go-back-line class="size-4" />
                                    {{ __('proxmoxve::manage.restore') }}
                                </x-button.secondary>
                                @if(!$backup['protected'])
                                    <x-button.danger wire:click="deleteBackup(@js($backup['volid']))"
                                                     wire:confirm="{{ __('proxmoxve::manage.backups_delete_confirm') }}"
                                                     :disabled="$activeTaskId !== null" class="w-full sm:w-auto">
                                        <x-ri-delete-bin-line class="size-4" />
                                        {{ __('proxmoxve::manage.delete') }}
                                    </x-button.danger>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-10 text-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                                <x-ri-safe-2-line class="size-6" />
                            </div>
                            <div>
                                <p class="text-sm font-medium text-base">{{ __('proxmoxve::manage.backups_empty_title') }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ __('proxmoxve::manage.backups_empty_body') }}</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </x-proxmoxve::card>
        @endif

        @if($restoreVolid)
            <x-modal :title="__('proxmoxve::manage.backups_restore_title')" open>
                <x-slot name="closeTrigger">
                    <div class="flex gap-4">
                        <button wire:click="cancelRestore" @click="open = false" class="text-primary-100">
                            <x-ri-close-fill class="size-6" />
                        </button>
                    </div>
                </x-slot>
                <div class="space-y-4">
                    <div class="flex items-start gap-3">
                        <x-ri-error-warning-line class="size-6 shrink-0 text-warning" />
                        <div class="space-y-2 text-sm">
                            <p class="text-base">{{ __('proxmoxve::manage.backups_restore_warning') }}</p>
                            <p class="break-all font-mono text-xs text-muted">{{ $restoreVolid }}</p>
                        </div>
                    </div>

                    <x-form.input name="restoreConfirm" :label="__('proxmoxve::manage.backups_restore_confirm_label')"
                                  wire:model="restoreConfirm" placeholder="RESTORE" autocomplete="off" />

                    <div class="flex flex-col gap-2 sm:flex-row-reverse">
                        <x-button.danger wire:click="restoreBackup" wire:loading.attr="disabled"
                                         :disabled="$restoreConfirm !== 'RESTORE'" class="w-full sm:w-auto">
                            <x-ri-arrow-go-back-line class="size-4" />
                            {{ __('proxmoxve::manage.backups_restore_button') }}
                        </x-button.danger>
                        <x-button.secondary wire:click="cancelRestore" @click="open = false" class="w-full sm:w-auto">
                            {{ __('proxmoxve::manage.cancel') }}
                        </x-button.secondary>
                    </div>
                </div>
            </x-modal>
        @endif
    </div>
</x-proxmoxve::layout>
