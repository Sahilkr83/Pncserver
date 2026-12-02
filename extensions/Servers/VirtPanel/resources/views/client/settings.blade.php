<x-virtpanel::layout :server="$server" :service="$service">
    <div wire:init="load" class="space-y-6">

        <x-virtpanel::card :title="__('virtpanel::manage.settings_info_title')" icon="ri-stack-line">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_vmid') }}</p>
                    <p class="mt-1 text-sm font-medium font-mono text-base">{{ $server->vmid }}</p>
                </div>
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_node') }}</p>
                    <p class="mt-1 text-sm font-medium text-base">{{ $server->node }}</p>
                </div>
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_cluster') }}</p>
                    <p class="mt-1 text-sm font-medium text-base">{{ $server->cluster->name }}</p>
                </div>
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_template') }}</p>
                    <p class="mt-1 text-sm font-medium text-base">{{ $server->template?->name ?? '—' }}</p>
                </div>
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_created') }}</p>
                    <p class="mt-1 text-sm font-medium text-base">{{ $server->created_at->toDayDateTimeString() }}</p>
                </div>
                <div class="rounded-xl bg-base/5 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.settings_primary_ip') }}</p>
                    <p class="mt-1 text-sm font-medium font-mono text-base">{{ $server->primaryIpv4() ?? $server->primaryIpv6() ?? '—' }}</p>
                </div>
            </div>
        </x-virtpanel::card>

        @if(!$loaded)
            <div class="pve-card animate-pulse space-y-4">
                <div class="h-4 w-2/5 rounded bg-background"></div>
                <div class="h-3 w-3/5 rounded-full bg-background"></div>
            </div>
        @else
            @if($hostnameAllowed)
                <x-virtpanel::card :title="__('virtpanel::manage.settings_hostname_title')" icon="ri-edit-line">
                    <x-form.input name="hostname" :label="__('virtpanel::manage.settings_hostname_label')" wire:model="hostname"
                                  maxlength="63" autocomplete="off" required />
                    <p class="mt-3 text-xs text-muted flex items-center gap-2">
                        <x-ri-information-line class="size-4 shrink-0" />
                        {{ __('virtpanel::manage.settings_hostname_note') }}
                    </p>

                    <div class="mt-5 flex justify-end">
                        <x-button.primary wire:click="saveHostname" wire:loading.attr="disabled"
                                          :disabled="$hostname === $server->hostname" class="w-full sm:w-auto">
                            <x-ri-check-line class="size-4" />
                            {{ __('virtpanel::manage.save') }}
                        </x-button.primary>
                    </div>
                </x-virtpanel::card>
            @endif

            @if($onbootAllowed)
                <x-virtpanel::card>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <x-ri-restart-line class="size-5" />
                            </span>
                            <div>
                                <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::manage.settings_onboot_title') }}</h2>
                                <p class="text-xs text-muted">{{ __('virtpanel::manage.settings_onboot_body') }}</p>
                            </div>
                        </div>
                        <x-form.toggle name="onboot" wire:model.live="onboot"
                                       :label="$onboot ? __('virtpanel::manage.enabled') : __('virtpanel::manage.disabled')" />
                    </div>
                </x-virtpanel::card>
            @endif

            @if($passwordAllowed)
                <x-virtpanel::card :title="__('virtpanel::manage.settings_password_title')" icon="ri-key-2-line">
                    <form wire:submit.prevent="savePassword" class="space-y-4">
                        <x-form.input name="newPassword" type="password" :label="__('virtpanel::manage.settings_password_label')"
                                      wire:model="newPassword" maxlength="64" autocomplete="new-password" required />
                        <p class="text-xs text-muted flex items-center gap-2">
                            <x-ri-information-line class="size-4 shrink-0" />
                            {{ __('virtpanel::manage.settings_password_note') }}
                        </p>

                        <div class="flex flex-wrap justify-end gap-3">
                            <button type="button" wire:click="generatePassword" wire:loading.attr="disabled"
                                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-base/10 px-4 py-2 text-sm font-semibold text-base transition-colors hover:bg-base/15 dark:text-white/90 w-full sm:w-auto">
                                <x-ri-magic-line class="size-4" />
                                {{ __('virtpanel::manage.settings_password_generate') }}
                            </button>
                            <x-button.primary type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
                                <x-ri-check-line class="size-4" />
                                {{ __('virtpanel::manage.save') }}
                            </x-button.primary>
                        </div>
                    </form>
                </x-virtpanel::card>
            @endif

            @if($isOwner)
            <x-virtpanel::card :title="__('virtpanel::manage.settings_privacy_title')" icon="ri-shield-user-line">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-error/10 text-error">
                            <x-ri-shield-user-line class="size-5" />
                        </span>
                        <div>
                            <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::manage.settings_privacy_title') }}</h2>
                            <p class="text-xs text-muted">{{ __('virtpanel::manage.settings_privacy_body') }}</p>
                        </div>
                    </div>
                    <x-form.toggle name="blockAdminConsole" wire:model.live="blockAdminConsole"
                                   :label="$blockAdminConsole ? __('virtpanel::manage.enabled') : __('virtpanel::manage.disabled')" />
                </div>
            </x-virtpanel::card>

            {{-- IP rotation requests --}}
            <x-virtpanel::card :title="__('virtpanel::manage.rotation_title')" icon="ri-refresh-line">
                <p class="mb-4 text-sm text-muted">{{ __('virtpanel::manage.rotation_body') }}</p>

                <div class="mb-4 space-y-2">
                    @forelse($server->ipAddresses as $ip)
                        <label class="flex items-center gap-3 rounded-xl bg-base/[0.03] p-3 transition-colors hover:bg-base/[0.05] cursor-pointer">
                            <input
                                type="checkbox"
                                wire:model="rotateSelected"
                                value="{{ $ip->id }}"
                                class="size-4 rounded border-base/20 bg-background text-primary focus:ring-primary"
                                :disabled="$ip->rotationRequests->where('status', 'pending')->isNotEmpty()"
                            />
                            <span class="rounded-md bg-info/10 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-info">{{ $ip->isIpv6() ? 'v6' : 'v4' }}</span>
                            <span class="font-mono text-sm text-base dark:text-white/95">{{ $ip->address }}</span>
                            @if($ip->rotationRequests->where('status', 'pending')->isNotEmpty())
                                <span class="ml-auto text-xs text-warning">{{ __('virtpanel::manage.rotation_pending') }}</span>
                            @endif
                        </label>
                    @empty
                        <p class="text-sm text-muted">{{ __('virtpanel::manage.rotation_no_ips') }}</p>
                    @endforelse
                </div>

                <div class="flex justify-end">
                    <button
                        type="button"
                        wire:click="$set('showRotateModal', true)"
                        :disabled="$rotateSelected === []"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-40 active:scale-[0.98] w-full sm:w-auto"
                    >
                        <x-ri-refresh-line class="size-4" />
                        {{ __('virtpanel::manage.rotation_request_button') }}
                    </button>
                </div>

                @if($rotateRequests->isNotEmpty())
                    <div class="mt-6 space-y-2">
                        <h4 class="text-sm font-semibold text-base dark:text-white/95">{{ __('virtpanel::manage.rotation_history_title') }}</h4>
                        @foreach($rotateRequests as $request)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-base/[0.03] p-3">
                                <div class="flex items-center gap-3">
                                    <span class="font-mono text-sm text-base dark:text-white/95">{{ $request->old_ip }}</span>
                                    @if($request->new_ip)
                                        <x-ri-arrow-right-line class="size-4 text-muted" />
                                        <span class="font-mono text-sm text-success">{{ $request->new_ip }}</span>
                                    @endif
                                    <span @class([
                                        'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider',
                                        'bg-warning/10 text-warning' => $request->status === 'pending',
                                        'bg-success/10 text-success' => $request->status === 'approved',
                                        'bg-error/10 text-error' => in_array($request->status, ['denied', 'cancelled']),
                                    ])>{{ ucfirst($request->status) }}</span>
                                    <span class="text-xs text-muted">{{ $request->requested_at->diffForHumans() }}</span>
                                </div>
                                @if($request->isPending())
                                    <button
                                        type="button"
                                        wire:click="cancelRotation([{{ $request->id }}])"
                                        wire:loading.attr="disabled"
                                        class="text-xs font-medium text-error underline underline-offset-2 hover:opacity-80"
                                    >
                                        {{ __('virtpanel::manage.rotation_withdraw') }}
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($showRotateModal)
                    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" wire:click.self="$set('showRotateModal', false)">
                        <div class="w-full max-w-lg rounded-2xl bg-background-secondary p-6 shadow-2xl">
                            <h3 class="text-lg font-semibold text-base dark:text-white/95">{{ __('virtpanel::manage.rotation_modal_title') }}</h3>
                            <p class="mt-1 text-sm text-muted">{{ __('virtpanel::manage.rotation_modal_body') }}</p>

                            <div class="mt-4 space-y-2">
                                @foreach($server->ipAddresses->whereIn('id', $rotateSelected) as $ip)
                                    <div class="flex items-center gap-3 rounded-xl bg-base/[0.03] p-3">
                                        <span class="rounded-md bg-info/10 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-info">{{ $ip->isIpv6() ? 'v6' : 'v4' }}</span>
                                        <span class="font-mono text-sm text-base dark:text-white/95">{{ $ip->address }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mt-6 flex flex-wrap justify-end gap-3">
                                <button type="button" wire:click="$set('showRotateModal', false)" class="rounded-lg bg-base/10 px-4 py-2 text-sm font-semibold text-base transition-colors hover:bg-base/15 dark:text-white/90">
                                    {{ __('virtpanel::manage.cancel') }}
                                </button>
                                <button type="button" wire:click="requestRotation" wire:loading.attr="disabled" class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-primary/90 active:scale-[0.98]">
                                    <x-ri-refresh-line class="size-4" />
                                    {{ __('virtpanel::manage.rotation_submit') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </x-virtpanel::card>
            @endif

            @if($reinstallAllowed)
                <div class="rounded-2xl border border-error/20 bg-error/5 p-6 space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 items-center justify-center rounded-xl bg-error/10 text-error">
                            <x-ri-error-warning-line class="size-5" />
                        </div>
                        <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::manage.settings_danger_title') }}</h2>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-base">{{ __('virtpanel::manage.settings_danger_reinstall') }}</p>
                            <p class="text-xs text-muted">{{ __('virtpanel::manage.settings_danger_reinstall_body') }}</p>
                        </div>
                        <a href="{{ route('virtpanel.reinstall', $service) }}" wire:navigate
                           class="inline-flex items-center justify-center gap-2 rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white transition-colors duration-200 hover:bg-error/90 active:scale-[0.98] w-full sm:w-auto">
                            <x-ri-refresh-line class="size-4" />
                            {{ __('virtpanel::virtpanel.reinstall') }}
                        </a>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-virtpanel::layout>
