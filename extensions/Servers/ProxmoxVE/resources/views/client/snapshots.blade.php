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

            @php $pct = $quota > 0 ? min(100, (int) round(count($snapshots) / $quota * 100)) : 0; @endphp
            <x-proxmoxve::card :title="__('proxmoxve::manage.snapshots_usage_title')" icon="ri-camera-lens-line">
                <div class="space-y-3">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-muted">{{ __('proxmoxve::manage.quota_used', ['used' => count($snapshots), 'max' => $quota]) }}</span>
                        <span class="font-semibold text-base">{{ $pct }}%</span>
                    </div>
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-base/10">
                        <div @class(['h-2.5 rounded-full transition-all duration-500', 'bg-primary' => $pct < 90, 'bg-error' => $pct >= 90]) style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::manage.snapshots_create_title')" icon="ri-add-line">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.input name="name" :label="__('proxmoxve::manage.snapshots_name')" wire:model="name"
                                  :placeholder="__('proxmoxve::manage.snapshots_name_placeholder')" maxlength="40" required />
                    <x-form.input name="description" :label="__('proxmoxve::manage.snapshots_description')"
                                  wire:model="description" :placeholder="__('proxmoxve::manage.snapshots_description_placeholder')"
                                  maxlength="191" />
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <x-form.toggle name="vmstate" wire:model="vmstate" :label="__('proxmoxve::manage.snapshots_vmstate')" />
                    <x-button.primary wire:click="createSnapshot" wire:loading.attr="disabled"
                                      :disabled="$busy || count($snapshots) >= $quota" class="w-full sm:w-auto">
                        <x-ri-add-line class="size-4" />
                        {{ __('proxmoxve::manage.snapshots_create_button') }}
                    </x-button.primary>
                </div>
                <p class="mt-3 text-xs text-muted">{{ __('proxmoxve::manage.snapshots_vmstate_help') }}</p>
                @if(count($snapshots) >= $quota)
                    <p class="mt-3 text-xs text-warning flex items-center gap-2">
                        <x-ri-error-warning-line class="size-4 shrink-0" />
                        {{ __('proxmoxve::manage.snapshots_quota_full') }}
                    </p>
                @endif
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::manage.snapshots_list_title')" icon="ri-camera-lens-line">
                <div class="space-y-4">
                    @forelse($snapshots as $snapshot)
                        <div class="flex gap-3">
                            <div class="flex flex-col items-center">
                                <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <x-ri-camera-lens-line class="size-4" />
                                </div>
                                @if(!$loop->last)
                                    <div class="mt-1 w-px grow bg-base/10"></div>
                                @endif
                            </div>
                            <div class="min-w-0 grow pb-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate font-mono text-sm font-medium text-base">{{ $snapshot['name'] }}</p>
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            <span class="text-xs text-muted">
                                                {{ $snapshot['snaptime'] ? \Carbon\Carbon::createFromTimestamp($snapshot['snaptime'])->toDayDateTimeString() : __('proxmoxve::manage.snapshots_unknown_date') }}
                                            </span>
                                            @if($snapshot['vmstate'])
                                                <span class="rounded-md bg-info/10 px-2 py-0.5 text-xs font-semibold text-info">{{ __('proxmoxve::manage.snapshots_ram_badge') }}</span>
                                            @endif
                                        </div>
                                        @if($snapshot['description'])
                                            <p class="mt-1 text-xs text-muted">{{ $snapshot['description'] }}</p>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 items-center gap-2">
                                        <x-button.secondary wire:click="confirmRollback(@js($snapshot['name']))"
                                                            :disabled="$busy" class="w-full sm:w-auto">
                                            <x-ri-arrow-go-back-line class="size-4" />
                                            {{ __('proxmoxve::manage.snapshots_rollback') }}
                                        </x-button.secondary>
                                        <x-button.danger wire:click="deleteSnapshot(@js($snapshot['name']))"
                                                         wire:confirm="{{ __('proxmoxve::manage.snapshots_delete_confirm') }}"
                                                         :disabled="$busy" class="w-full sm:w-auto">
                                            <x-ri-delete-bin-line class="size-4" />
                                            {{ __('proxmoxve::manage.delete') }}
                                        </x-button.danger>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-10 text-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                                <x-ri-camera-lens-line class="size-6" />
                            </div>
                            <div>
                                <p class="text-sm font-medium text-base">{{ __('proxmoxve::manage.snapshots_empty_title') }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ __('proxmoxve::manage.snapshots_empty_body') }}</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </x-proxmoxve::card>
        @endif

        @if($rollbackName)
            <x-modal :title="__('proxmoxve::manage.snapshots_rollback_title')" open>
                <x-slot name="closeTrigger">
                    <div class="flex gap-4">
                        <button wire:click="cancelRollback" @click="open = false" class="text-primary-100">
                            <x-ri-close-fill class="size-6" />
                        </button>
                    </div>
                </x-slot>
                <div class="space-y-4">
                    <div class="flex items-start gap-3">
                        <x-ri-error-warning-line class="size-6 shrink-0 text-warning" />
                        <div class="space-y-2 text-sm">
                            <p class="text-base">{{ __('proxmoxve::manage.snapshots_rollback_warning') }}</p>
                            <p class="font-mono text-xs text-muted">{{ $rollbackName }}</p>
                        </div>
                    </div>

                    <x-form.input name="rollbackConfirm" :label="__('proxmoxve::manage.snapshots_rollback_confirm_label')"
                                  wire:model="rollbackConfirm" :placeholder="$rollbackName" autocomplete="off" />

                    <x-form.toggle name="startAfter" wire:model="startAfter" :label="__('proxmoxve::manage.snapshots_start_after')" />

                    <div class="flex flex-col gap-2 sm:flex-row-reverse">
                        <x-button.danger wire:click="rollbackSnapshot" wire:loading.attr="disabled"
                                         :disabled="$rollbackConfirm !== $rollbackName" class="w-full sm:w-auto">
                            <x-ri-arrow-go-back-line class="size-4" />
                            {{ __('proxmoxve::manage.snapshots_rollback_button') }}
                        </x-button.danger>
                        <x-button.secondary wire:click="cancelRollback" @click="open = false" class="w-full sm:w-auto">
                            {{ __('proxmoxve::manage.cancel') }}
                        </x-button.secondary>
                    </div>
                </div>
            </x-modal>
        @endif
    </div>
</x-proxmoxve::layout>
