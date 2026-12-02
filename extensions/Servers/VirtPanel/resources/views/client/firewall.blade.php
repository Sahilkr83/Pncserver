<x-virtpanel::layout :server="$server" :service="$service">
    <div wire:init="load" class="space-y-6">

        @if(!$loaded)
            <div class="pve-card space-y-4 animate-pulse">
                <div class="h-4 w-1/3 rounded bg-background"></div>
                <div class="h-3 w-2/3 rounded-full bg-background"></div>
            </div>
            <div class="pve-card space-y-4 animate-pulse">
                <div class="h-4 w-1/2 rounded bg-background"></div>
                <div class="h-3 w-full rounded-full bg-background"></div>
                <div class="h-3 w-3/4 rounded-full bg-background"></div>
            </div>
        @else
            @if($loadError)
                <div class="flex flex-wrap items-center gap-3 rounded-xl border border-warning/20 bg-warning/5 px-4 py-3 text-sm text-warning">
                    <x-ri-error-warning-line class="size-5 shrink-0" />
                    <span class="flex-1">{{ $loadError }}</span>
                    <x-button.secondary wire:click="load" class="w-full sm:w-auto">
                        {{ __('virtpanel::manage.retry') }}
                    </x-button.secondary>
                </div>
            @endif

            <x-virtpanel::card>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <x-ri-shield-check-line class="size-5" />
                        </span>
                        <div>
                            <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('virtpanel::manage.firewall_title') }}</h2>
                            <p class="text-xs text-muted">{{ __('virtpanel::manage.firewall_subtitle') }}</p>
                        </div>
                    </div>
                    <x-form.toggle name="firewallEnabled" wire:model.live="firewallEnabled"
                                   wire:confirm="{{ __('virtpanel::manage.firewall_toggle_confirm') }}"
                                   :label="$firewallEnabled ? __('virtpanel::manage.enabled') : __('virtpanel::manage.disabled')" />
                </div>
                <div class="mt-4 flex flex-wrap gap-2 text-xs">
                    <span class="rounded-md bg-base/5 px-2 py-1 text-muted">
                        {{ __('virtpanel::manage.firewall_policy_in') }}:
                        <span @class(['font-semibold', 'text-success' => $policyIn === 'ACCEPT', 'text-error' => $policyIn !== 'ACCEPT'])>{{ $policyIn }}</span>
                    </span>
                    <span class="rounded-md bg-base/5 px-2 py-1 text-muted">
                        {{ __('virtpanel::manage.firewall_policy_out') }}:
                        <span @class(['font-semibold', 'text-success' => $policyOut === 'ACCEPT', 'text-error' => $policyOut !== 'ACCEPT'])>{{ $policyOut }}</span>
                    </span>
                </div>
            </x-virtpanel::card>

            <x-virtpanel::card>
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <x-ri-list-check class="size-4.5" />
                        </span>
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ __('virtpanel::manage.firewall_rules_title') }}</h3>
                    </div>
                    <x-button.primary wire:click="openRuleForm" class="w-full sm:w-auto">
                        <x-ri-add-line class="size-4" />
                        {{ __('virtpanel::manage.firewall_add_rule') }}
                    </x-button.primary>
                </div>
                <div class="space-y-3">
                    @forelse($fwRules as $rule)
                        <div class="flex flex-col gap-4 rounded-xl border border-base/5 p-4 md:flex-row md:items-center md:justify-between {{ !($rule['enable'] ?? true) ? 'opacity-60' : '' }}">
                            <div class="min-w-0 space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs text-muted">#{{ $rule['pos'] }}</span>
                                    <span class="rounded-md bg-base/5 px-2 py-0.5 text-xs uppercase text-muted">{{ $rule['type'] ?? 'in' }}</span>
                                    <span @class([
                                        'rounded-md px-2 py-0.5 text-xs font-semibold',
                                        'bg-success/10 text-success' => ($rule['action'] ?? '') === 'ACCEPT',
                                        'bg-error/10 text-error' => ($rule['action'] ?? '') === 'DROP',
                                        'bg-warning/10 text-warning' => ($rule['action'] ?? '') === 'REJECT',
                                    ])>{{ $rule['action'] ?? '?' }}</span>
                                    @if(!empty($rule['macro']))
                                        <span class="rounded-md bg-info/10 px-2 py-0.5 text-xs text-info">{{ $rule['macro'] }}</span>
                                    @elseif(!empty($rule['proto']))
                                        <span class="rounded-md bg-base/5 px-2 py-0.5 text-xs uppercase text-muted">{{ $rule['proto'] }}</span>
                                    @endif
                                    @if(!($rule['enable'] ?? true))
                                        <span class="rounded-md bg-base/5 px-2 py-0.5 text-xs text-muted">{{ __('virtpanel::manage.disabled') }}</span>
                                    @endif
                                </div>
                                <p class="font-mono text-xs text-muted break-all">
                                    {{ ($rule['source'] ?? '') !== '' ? $rule['source'] : '*' }}
                                    <span class="text-base/50">→</span>
                                    {{ ($rule['dest'] ?? '') !== '' ? $rule['dest'] : '' }}{{ !empty($rule['dport']) ? ':' . $rule['dport'] : '' }}{{ !empty($rule['sport']) ? ' (sport ' . $rule['sport'] . ')' : '' }}
                                </p>
                                @if(!empty($rule['comment']))
                                    <p class="text-xs text-muted">{{ $rule['comment'] }}</p>
                                @endif
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <x-button.secondary wire:click="moveRule({{ $rule['pos'] }}, 'up')"
                                                    :disabled="$loop->first" class="w-full sm:w-auto px-2.5" :title="__('virtpanel::manage.firewall_move_up')">
                                    <x-ri-arrow-up-s-line class="size-4" />
                                </x-button.secondary>
                                <x-button.secondary wire:click="moveRule({{ $rule['pos'] }}, 'down')"
                                                    :disabled="$loop->last" class="w-full sm:w-auto px-2.5" :title="__('virtpanel::manage.firewall_move_down')">
                                    <x-ri-arrow-down-s-line class="size-4" />
                                </x-button.secondary>
                                <x-button.secondary wire:click="openRuleForm({{ $rule['pos'] }})" class="w-full sm:w-auto">
                                    <x-ri-edit-line class="size-4" />
                                </x-button.secondary>
                                <x-button.danger wire:click="deleteRule({{ $rule['pos'] }})"
                                                 wire:confirm="{{ __('virtpanel::manage.firewall_delete_confirm') }}" class="w-full sm:w-auto">
                                    <x-ri-delete-bin-line class="size-4" />
                                </x-button.danger>
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-10 text-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                                <x-ri-shield-flash-line class="size-6" />
                            </div>
                            <div>
                                <p class="text-sm font-medium text-base">{{ __('virtpanel::manage.firewall_empty_title') }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ __('virtpanel::manage.firewall_empty_body') }}</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </x-virtpanel::card>
        @endif

        @if($showRuleForm)
            <x-modal :title="$editingPos === null ? __('virtpanel::manage.firewall_add_title') : __('virtpanel::manage.firewall_edit_title', ['pos' => $editingPos])" open>
                <x-slot name="closeTrigger">
                    <div class="flex gap-4">
                        <button wire:click="cancelRuleForm" @click="open = false" class="text-primary-100">
                            <x-ri-close-fill class="size-6" />
                        </button>
                    </div>
                </x-slot>
                <div class="space-y-4" x-data="{ macro: @entangle('macro') }">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-form.select name="type" :label="__('virtpanel::manage.firewall_type')" wire:model="type" required>
                            <option value="in">{{ __('virtpanel::manage.firewall_type_in') }}</option>
                            <option value="out">{{ __('virtpanel::manage.firewall_type_out') }}</option>
                        </x-form.select>
                        <x-form.select name="action" :label="__('virtpanel::manage.firewall_action')" wire:model="action" required>
                            <option value="ACCEPT">ACCEPT</option>
                            <option value="DROP">DROP</option>
                            <option value="REJECT">REJECT</option>
                        </x-form.select>
                    </div>

                    <x-form.select name="macro" :label="__('virtpanel::manage.firewall_macro')" x-model="macro">
                        <option value="">{{ __('virtpanel::manage.firewall_macro_none') }}</option>
                        <option value="HTTP">HTTP</option>
                        <option value="HTTPS">HTTPS</option>
                        <option value="SSH">SSH</option>
                        <option value="Ping">Ping (ICMP)</option>
                    </x-form.select>
                    <p class="text-xs text-muted" x-show="macro" x-cloak>{{ __('virtpanel::manage.firewall_macro_hint') }}</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="!macro" x-cloak>
                        <x-form.select name="proto" :label="__('virtpanel::manage.firewall_proto')" wire:model="proto">
                            <option value="">{{ __('virtpanel::manage.firewall_proto_any') }}</option>
                            <option value="tcp">TCP</option>
                            <option value="udp">UDP</option>
                            <option value="icmp">ICMP</option>
                            <option value="icmpv6">ICMPv6</option>
                        </x-form.select>
                        <div class="grid grid-cols-2 gap-4">
                            <x-form.input name="dport" :label="__('virtpanel::manage.firewall_dport')" wire:model="dport"
                                          placeholder="80 or 8000:8100" autocomplete="off" />
                            <x-form.input name="sport" :label="__('virtpanel::manage.firewall_sport')" wire:model="sport"
                                          placeholder="1024:65535" autocomplete="off" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-form.input name="source" :label="__('virtpanel::manage.firewall_source')" wire:model="source"
                                      placeholder="192.0.2.0/24" autocomplete="off" />
                        <x-form.input name="dest" :label="__('virtpanel::manage.firewall_dest')" wire:model="dest"
                                      placeholder="203.0.113.10" autocomplete="off" />
                    </div>

                    <x-form.input name="comment" :label="__('virtpanel::manage.firewall_comment')" wire:model="comment"
                                  maxlength="128" autocomplete="off" />

                    <x-form.toggle name="ruleEnabled" wire:model="ruleEnabled" :label="__('virtpanel::manage.firewall_rule_enabled')" />

                    <div class="flex flex-col sm:flex-row-reverse gap-2">
                        <x-button.primary wire:click="saveRule" wire:loading.attr="disabled" class="w-full sm:w-auto">
                            <x-ri-check-line class="size-4" />
                            {{ __('virtpanel::manage.save') }}
                        </x-button.primary>
                        <x-button.secondary wire:click="cancelRuleForm" @click="open = false" class="w-full sm:w-auto">
                            {{ __('virtpanel::manage.cancel') }}
                        </x-button.secondary>
                    </div>
                </div>
            </x-modal>
        @endif
    </div>
</x-virtpanel::layout>
