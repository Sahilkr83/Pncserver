<x-virtpanel::layout :server="$server" :service="$service">
    <div class="space-y-6">

        <x-virtpanel::card>
            <div class="vp-between">
                <div style="display:flex; align-items:center; gap:.75rem; min-width:0;">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <x-ri-notification-3-line class="size-5" />
                    </span>
                    <div>
                        <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::manage.alerts_master_title') }}</h2>
                        <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_master_body') }}</p>
                    </div>
                </div>
                <x-form.toggle name="enabled" wire:model.live="enabled"
                               :label="$enabled ? __('virtpanel::manage.enabled') : __('virtpanel::manage.disabled')" />
            </div>
        </x-virtpanel::card>

        <x-virtpanel::card :title="__('virtpanel::manage.alerts_what_title')" icon="ri-alarm-warning-line">
            <div style="display:flex; flex-direction:column; gap:1.25rem;">
                <div class="vp-grid vp-grid-3">
                    <div class="vp-box">
                        <x-form.toggle name="cpu" wire:model="cpu" :label="__('virtpanel::manage.alerts_cpu')" />
                        <x-form.input name="cpuThreshold" type="number" min="50" max="100" wire:model="cpuThreshold"
                                      :label="__('virtpanel::manage.alerts_threshold')" />
                    </div>
                    <div class="vp-box">
                        <x-form.toggle name="mem" wire:model="mem" :label="__('virtpanel::manage.alerts_mem')" />
                        <x-form.input name="memThreshold" type="number" min="50" max="100" wire:model="memThreshold"
                                      :label="__('virtpanel::manage.alerts_threshold')" />
                    </div>
                    <div class="vp-box">
                        <x-form.toggle name="disk" wire:model="disk" :label="__('virtpanel::manage.alerts_disk')" />
                        <x-form.input name="diskThreshold" type="number" min="50" max="100" wire:model="diskThreshold"
                                      :label="__('virtpanel::manage.alerts_threshold')" />
                        <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_disk_agent') }}</p>
                    </div>
                </div>

                <div class="vp-grid vp-grid-2">
                    <div class="vp-box" style="gap:.35rem;">
                        <x-form.toggle name="down" wire:model="down" :label="__('virtpanel::manage.alerts_down')" />
                        <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_down_hint') }}</p>
                    </div>
                    <div class="vp-box" style="gap:.35rem;">
                        <x-form.toggle name="traffic" wire:model="traffic" :label="__('virtpanel::manage.alerts_traffic')" />
                        <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_traffic_hint') }}</p>
                    </div>
                </div>

                @if($autoRestartAllowed)
                    <div class="vp-box" style="gap:.35rem;">
                        <x-form.toggle name="autoRestart" wire:model="autoRestart" :label="__('virtpanel::manage.alerts_autorestart')" />
                        <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_autorestart_hint') }}</p>
                    </div>
                @endif
            </div>
        </x-virtpanel::card>

        <x-virtpanel::card :title="__('virtpanel::manage.alerts_channels_title')" icon="ri-send-plane-line">
            <div style="display:flex; flex-direction:column; gap:1.25rem;">
                <p class="text-xs text-muted">{{ __('virtpanel::manage.alerts_channels_hint') }}</p>

                <x-form.input name="extraEmail" type="email" wire:model="extraEmail" maxlength="190" autocomplete="off"
                              :label="__('virtpanel::manage.alerts_extra_email')" placeholder="ops@example.com" />

                <div class="vp-btns">
                    <x-button.primary wire:click="save" wire:loading.attr="disabled" class="w-full sm:w-auto">
                        <x-ri-check-line class="size-4" />
                        {{ __('virtpanel::manage.save') }}
                    </x-button.primary>
                    <x-button.secondary wire:click="sendTestEmail" wire:loading.attr="disabled" class="w-full sm:w-auto">
                        <x-ri-mail-send-line class="size-4" />
                        {{ __('virtpanel::manage.alerts_send_test_email') }}
                    </x-button.secondary>
                </div>
            </div>
        </x-virtpanel::card>

        <x-virtpanel::card :title="__('virtpanel::manage.alerts_history_title')" icon="ri-history-line">
            @forelse($history as $alert)
                <div class="vp-row vp-alert-row" style="margin-bottom:.5rem;">
                    <div>
                        <p class="text-sm font-medium text-base">{{ $alert->message }}</p>
                        <p class="text-xs text-muted">{{ strtoupper($alert->type) }} · {{ $alert->created_at?->diffForHumans() }}</p>
                    </div>
                    <span @class([
                        'vp-badge',
                        'vp-badge-error' => $alert->severity === 'critical',
                        'vp-badge-warning' => $alert->severity === 'warning',
                        'vp-badge-neutral' => $alert->severity === 'info',
                    ])>{{ ucfirst($alert->severity) }}</span>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('virtpanel::manage.alerts_history_empty') }}</p>
            @endforelse
        </x-virtpanel::card>
    </div>
</x-virtpanel::layout>
