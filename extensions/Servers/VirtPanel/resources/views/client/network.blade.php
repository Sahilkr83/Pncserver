<x-virtpanel::layout :server="$server" :service="$service">
    <div wire:init="load" class="space-y-6">

        @if(!$loaded)
            <div class="pve-card animate-pulse space-y-4">
                <div class="h-4 w-1/3 rounded bg-background"></div>
                <div class="h-3 w-full rounded-full bg-background"></div>
                <div class="h-3 w-2/3 rounded-full bg-background"></div>
            </div>
            <div class="pve-card animate-pulse space-y-4">
                <div class="h-4 w-2/5 rounded bg-background"></div>
                <div class="h-3 w-3/5 rounded-full bg-background"></div>
            </div>
        @else
            <x-virtpanel::card :title="__('virtpanel::manage.network_ips_title')" icon="ri-global-line">
                <div class="space-y-3">
                    @if($ipLimit > 0 || $buyUrl)
                        <div class="vp-between">
                            <span class="text-xs text-muted">
                                @if($ipLimit > 0)
                                    {{ __('virtpanel::manage.network_ip_count', ['used' => count($addresses), 'max' => $ipLimit]) }}
                                @endif
                            </span>
                            @if($buyUrl && ($ipLimit === 0 || count($addresses) < $ipLimit))
                                <a href="{{ $buyUrl }}" wire:navigate class="vp-btn-outline" style="max-width:100%;">
                                    <x-ri-add-circle-line />
                                    {{ __('virtpanel::manage.network_buy_ip') }}
                                </a>
                            @endif
                        </div>
                    @endif

                    @if($rebootHint)
                        <p class="vp-note">
                            <x-ri-information-line />
                            <span>{{ __('virtpanel::manage.network_reboot_hint') }}</span>
                        </p>
                    @endif

                    @forelse($addresses as $ip)
                        <div class="rounded-xl border border-base/5 p-4 space-y-4">
                            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                                <div class="flex min-w-0 flex-wrap items-center gap-3">
                                    <span class="font-mono text-sm font-medium text-base">{{ $ip['cidr'] }}</span>
                                    <span @class([
                                        'text-xs font-semibold px-2 py-0.5 rounded-md',
                                        'bg-info/10 text-info' => $ip['type'] === 'ipv4',
                                        'bg-primary/10 text-primary' => $ip['type'] === 'ipv6',
                                    ])>{{ strtoupper($ip['type']) }}</span>
                                    @if($ip['primary'])
                                        <span class="rounded-md bg-success/10 px-2 py-0.5 text-xs font-semibold text-success">{{ __('virtpanel::manage.network_primary') }}</span>
                                    @endif
                                    @if($ip['ovh_managed'])
                                        <span class="rounded-md bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">{{ __('virtpanel::manage.network_ovh_badge') }}</span>
                                    @endif
                                    @if($ip['extra'])
                                        <span class="vp-tag">{{ __('virtpanel::manage.network_extra_badge') }}</span>
                                    @endif
                                    @if($ip['nic'] !== null)
                                        <span class="vp-tag" style="font-family:ui-monospace,monospace;">net{{ $ip['nic'] }}</span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
                                    @if($ip['gateway'])
                                        <span>{{ __('virtpanel::manage.network_gateway') }}: <span class="font-mono text-base">{{ $ip['gateway'] }}</span></span>
                                    @endif
                                    @if($ip['pool'])
                                        <span>{{ __('virtpanel::manage.network_pool') }}: {{ $ip['pool'] }}</span>
                                    @endif
                                    @if($ip['mac'])
                                        <span class="inline-flex items-center gap-1"
                                              x-data="{
                                                  copied: false,
                                                  copy() {
                                                      if (navigator.clipboard) {
                                                          navigator.clipboard.writeText(@js($ip['mac'])).then(() => { this.copied = true; setTimeout(() => this.copied = false, 1500); });
                                                      }
                                                  }
                                              }">
                                            <span>{{ __('virtpanel::manage.network_mac') }}: <span class="font-mono text-base">{{ $ip['mac'] }}</span></span>
                                            <button type="button" @click="copy()"
                                                    class="inline-flex text-muted transition-colors hover:text-base cursor-pointer"
                                                    :title="copied ? @js(__('virtpanel::manage.copied')) : @js(__('virtpanel::manage.copy'))">
                                                <x-ri-clipboard-line x-show="!copied" class="size-3.5" />
                                                <x-ri-check-line x-show="copied" class="size-3.5 text-success" style="display: none;" />
                                            </button>
                                        </span>
                                    @endif
                                </div>
                            </div>

                            @if($ip['releasable'])
                                <div class="vp-end" style="border-top:1px solid var(--vp-border); padding-top:.75rem;">
                                    <x-button.danger wire:click="releaseIp({{ $ip['id'] }})"
                                                     wire:confirm="{{ __('virtpanel::manage.network_release_confirm', ['ip' => $ip['address']]) }}"
                                                     class="w-full sm:w-auto">
                                        <x-ri-delete-bin-line class="size-4" />
                                        {{ __('virtpanel::manage.network_release') }}
                                    </x-button.danger>
                                </div>
                            @endif

                            @if($rdnsAllowed)
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-base/5 pt-3 text-xs">
                                    @if($ip['ovh_managed'])
                                        <span class="text-muted">
                                            {{ __('virtpanel::manage.network_rdns_current') }}:
                                            <span class="font-mono text-base">{{ $ip['rdns'] ?? '—' }}</span>
                                        </span>
                                        <span class="ms-auto flex items-center gap-2">
                                            <x-button.secondary wire:click="openReverseModal({{ $ip['id'] }})" class="w-full sm:w-auto">
                                                <x-ri-edit-line class="size-4" />
                                                {{ __('virtpanel::manage.network_rdns_set') }}
                                            </x-button.secondary>
                                            @if($ip['rdns'])
                                                <x-button.danger wire:click="removeReverse({{ $ip['id'] }})"
                                                                 wire:confirm="{{ __('virtpanel::manage.network_rdns_remove_confirm', ['ip' => $ip['address']]) }}"
                                                                 class="w-full sm:w-auto">
                                                    <x-ri-delete-bin-line class="size-4" />
                                                    {{ __('virtpanel::manage.network_rdns_remove') }}
                                                </x-button.danger>
                                            @endif
                                        </span>
                                    @else
                                        <span class="text-muted inline-flex items-center gap-1.5">
                                            <x-ri-lock-line class="size-3.5 shrink-0" />
                                            {{ __('virtpanel::manage.network_rdns_provider_managed') }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-10 text-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                                <x-ri-global-line class="size-6" />
                            </div>
                            <div>
                                <p class="text-sm font-medium text-base">{{ __('virtpanel::manage.network_ips_empty_title') }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ __('virtpanel::manage.network_ips_empty_body') }}</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </x-virtpanel::card>

            <x-virtpanel::card :title="__('virtpanel::manage.network_nic_title')" icon="ri-cpu-line">
                @if($nic)
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="rounded-xl bg-base/5 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.network_nic_model') }}</p>
                            <p class="mt-1 text-sm font-medium text-base">{{ $nic['model'] ?? '—' }}</p>
                        </div>
                        <div class="rounded-xl bg-base/5 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.network_nic_mac') }}</p>
                            <p class="mt-1 flex items-center gap-2 text-sm font-medium font-mono text-base"
                               x-data="{
                                   copied: false,
                                   copy() {
                                       if (navigator.clipboard) {
                                           navigator.clipboard.writeText(@js($nic['mac'] ?? '')).then(() => { this.copied = true; setTimeout(() => this.copied = false, 1500); });
                                       }
                                   }
                               }">
                                <span style="overflow-wrap:anywhere;">{{ $nic['mac'] ?? '—' }}</span>
                                @if(!empty($nic['mac']))
                                    <button type="button" @click="copy()"
                                            class="inline-flex shrink-0 text-muted transition-colors hover:text-base cursor-pointer"
                                            :title="copied ? @js(__('virtpanel::manage.copied')) : @js(__('virtpanel::manage.copy'))"
                                            aria-label="{{ __('virtpanel::manage.copy') }}">
                                        <x-ri-clipboard-line x-show="!copied" class="size-4" />
                                        <x-ri-check-line x-show="copied" class="size-4 text-success" style="display: none;" />
                                    </button>
                                @endif
                            </p>
                        </div>
                        <div class="rounded-xl bg-base/5 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.network_nic_bridge') }}</p>
                            <p class="mt-1 text-sm font-medium text-base">
                                {{ $nic['bridge'] ?? '—' }}@if($nic['vlan']) <span class="text-muted">· VLAN {{ $nic['vlan'] }}</span>@endif
                            </p>
                        </div>
                        <div class="rounded-xl bg-base/5 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.network_nic_rate') }}</p>
                            <p class="mt-1 text-sm font-medium text-base">
                                {{ $nic['rate'] ? $nic['rate'] . ' MB/s' : __('virtpanel::manage.network_nic_unlimited') }}
                            </p>
                        </div>
                    </div>
                @else
                    <p class="text-sm text-muted flex items-center gap-2">
                        <x-ri-information-line class="size-5 shrink-0" />
                        {{ __('virtpanel::manage.network_nic_unavailable') }}
                    </p>
                @endif
            </x-virtpanel::card>

            <x-virtpanel::card :title="__('virtpanel::manage.network_guest_title')" icon="ri-wifi-line">
                @if(!$agentRunning)
                    <p class="text-sm text-muted flex items-center gap-2">
                        <x-ri-information-line class="size-5 shrink-0" />
                        {{ __('virtpanel::manage.network_agent_off') }}
                    </p>
                @elseif($guestInterfaces === [])
                    <p class="text-sm text-muted">{{ __('virtpanel::manage.network_guest_empty') }}</p>
                @else
                    <div class="space-y-3">
                        @foreach($guestInterfaces as $iface)
                            <div class="rounded-xl border border-base/5 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium text-base">{{ $iface['name'] ?: __('virtpanel::manage.network_guest_iface') }}</span>
                                    @if($iface['mac'])
                                        <span class="font-mono text-xs text-muted">{{ $iface['mac'] }}</span>
                                    @endif
                                </div>
                                @if($iface['addresses'] !== [])
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach($iface['addresses'] as $addr)
                                            <span class="rounded-md bg-base/5 px-2 py-1 font-mono text-xs text-base">
                                                {{ $addr['address'] }}{{ $addr['prefix'] !== null ? '/' . $addr['prefix'] : '' }}
                                                <span class="text-muted">{{ $addr['type'] }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="mt-1 text-xs text-muted">{{ __('virtpanel::manage.network_guest_no_ips') }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-virtpanel::card>

            <x-virtpanel::card :title="__('virtpanel::manage.network_antispoof_title')" icon="ri-shield-check-line">
                @if($antiSpoof === null)
                    <p class="text-sm text-muted flex items-center gap-2">
                        <x-ri-information-line class="size-5 shrink-0" />
                        {{ __('virtpanel::manage.network_antispoof_unavailable') }}
                    </p>
                @else
                    <div class="flex flex-wrap gap-2">
                        <span @class([
                            'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold',
                            'bg-success/10 text-success' => $antiSpoof['ipfilter'],
                            'bg-error/10 text-error' => !$antiSpoof['ipfilter'],
                        ])>
                            @if($antiSpoof['ipfilter'])
                                <x-ri-shield-check-line class="size-4" />
                                {{ __('virtpanel::manage.network_antispoof_on') }}
                            @else
                                <x-ri-shield-flash-line class="size-4" />
                                {{ __('virtpanel::manage.network_antispoof_off') }}
                            @endif
                        </span>
                        <span @class([
                            'rounded-md px-2 py-0.5 text-xs font-semibold',
                            'bg-success/10 text-success' => $antiSpoof['macfilter'],
                            'bg-base/5 text-muted' => !$antiSpoof['macfilter'],
                        ])>
                            {{ __('virtpanel::manage.network_macfilter') }}: {{ $antiSpoof['macfilter'] ? __('virtpanel::manage.enabled') : __('virtpanel::manage.disabled') }}
                        </span>
                    </div>
                    <p class="mt-3 text-xs text-muted">{{ __('virtpanel::manage.network_antispoof_hint') }}</p>
                @endif
            </x-virtpanel::card>

            @if($rdnsAddressId)
                @php($rdnsTarget = collect($addresses)->firstWhere('id', $rdnsAddressId))
                <x-modal :title="__('virtpanel::manage.network_rdns_modal_title')" open>
                    <x-slot name="closeTrigger">
                        <div class="flex gap-4">
                            <button wire:click="cancelReverseModal" @click="open = false" class="text-primary-100">
                                <x-ri-close-fill class="size-6" />
                            </button>
                        </div>
                    </x-slot>
                    <div class="space-y-4">
                        <p class="text-sm text-muted">
                            {{ __('virtpanel::manage.network_rdns_modal_body', ['ip' => $rdnsTarget['address'] ?? '']) }}
                        </p>

                        <x-form.input name="rdnsHostname" :label="__('virtpanel::manage.network_rdns_hostname')"
                                      wire:model="rdnsHostname" placeholder="mail.example.com"
                                      maxlength="253" autocomplete="off" required />
                        <p class="text-xs text-muted flex items-center gap-2">
                            <x-ri-information-line class="size-4 shrink-0" />
                            {{ __('virtpanel::manage.network_rdns_hostname_hint') }}
                        </p>

                        <div class="flex flex-col gap-2 sm:flex-row-reverse">
                            <x-button.primary wire:click="saveReverse" wire:loading.attr="disabled" class="w-full sm:w-auto">
                                <x-ri-check-line class="size-4" />
                                {{ __('virtpanel::manage.save') }}
                            </x-button.primary>
                            <x-button.secondary wire:click="cancelReverseModal" @click="open = false" class="w-full sm:w-auto">
                                {{ __('virtpanel::manage.cancel') }}
                            </x-button.secondary>
                        </div>
                    </div>
                </x-modal>
            @endif
        @endif
    </div>
</x-virtpanel::layout>
