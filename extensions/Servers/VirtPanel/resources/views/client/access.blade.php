<x-virtpanel::layout :server="$server" :service="$service">
    <div style="display:flex; flex-direction:column; gap:1.25rem; min-width:0;">

        <x-virtpanel::card :title="__('virtpanel::manage.share_invite_title')" icon="ri-user-add-line">
            <div style="display:flex; flex-direction:column; gap:1.25rem;">
                <p class="vp-note">
                    <x-ri-information-line />
                    <span>{{ __('virtpanel::manage.share_intro') }}</span>
                </p>

                <x-form.input name="email" type="email" wire:model="email" maxlength="190" autocomplete="off"
                              :label="__('virtpanel::manage.share_email')" placeholder="name@example.com" />

                <div>
                    <p class="text-sm font-medium text-base" style="margin-bottom:.6rem;">{{ __('virtpanel::manage.share_can_do') }}</p>
                    <div class="vp-grid vp-grid-2" style="gap:.75rem;">
                        @foreach($permissionMeta as $key => $meta)
                            <div class="vp-box" style="gap:.3rem;">
                                <x-form.toggle name="perm_{{ $key }}" wire:model="perms.{{ $key }}" :label="$meta[0]" />
                                <p class="text-xs text-muted">{{ $meta[1] }}
                                    @if($meta[2])
                                        <span class="vp-tag" style="background:var(--vp-bad-soft); color:var(--vp-bad-text);">{{ __('virtpanel::manage.share_sensitive') }}</span>
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="vp-btns">
                    <x-button.primary wire:click="invite" wire:loading.attr="disabled" class="w-full sm:w-auto">
                        <x-ri-send-plane-line class="size-4" />
                        {{ __('virtpanel::manage.share_send_invite') }}
                    </x-button.primary>
                </div>
            </div>
        </x-virtpanel::card>

        <x-virtpanel::card :title="__('virtpanel::manage.share_list_title')" icon="ri-team-line">
            @forelse($shares as $share)
                <div class="vp-box" style="margin-bottom:.9rem;">
                    <div class="vp-between">
                        <div style="min-width:0;">
                            <p class="text-sm font-semibold text-base" style="overflow-wrap:anywhere;">{{ $share->user?->name ?: $share->email }}</p>
                            <p class="text-xs text-muted" style="overflow-wrap:anywhere;">{{ $share->email }}</p>
                        </div>
                        @if($share->isActive())
                            <span class="vp-badge vp-badge-success">{{ __('virtpanel::manage.share_status_active') }}</span>
                        @elseif($share->isExpired())
                            <span class="vp-badge vp-badge-error">{{ __('virtpanel::manage.share_status_expired') }}</span>
                        @else
                            <span class="vp-badge vp-badge-warning">{{ __('virtpanel::manage.share_status_pending') }}</span>
                        @endif
                    </div>

                    <div class="vp-grid vp-grid-2" style="gap:.5rem;">
                        @foreach($permissionMeta as $key => $meta)
                            <x-form.toggle name="perm_{{ $share->id }}_{{ $key }}" wire:model="editPerms.{{ $share->id }}.{{ $key }}" :label="$meta[0]" />
                        @endforeach
                    </div>

                    <div class="vp-btns">
                        <x-button.primary wire:click="savePermissions({{ $share->id }})" wire:loading.attr="disabled" class="w-full sm:w-auto">
                            <x-ri-check-line class="size-4" />
                            {{ __('virtpanel::manage.share_save') }}
                        </x-button.primary>
                        @unless($share->isActive())
                            <x-button.secondary wire:click="resend({{ $share->id }})" wire:loading.attr="disabled" class="w-full sm:w-auto">
                                <x-ri-mail-send-line class="size-4" />
                                {{ __('virtpanel::manage.share_resend') }}
                            </x-button.secondary>
                        @endunless
                        <x-button.danger wire:click="revoke({{ $share->id }})"
                                         wire:confirm="{{ __('virtpanel::manage.share_revoke_confirm', ['email' => $share->email]) }}"
                                         class="w-full sm:w-auto">
                            <x-ri-delete-bin-line class="size-4" />
                            {{ $share->isActive() ? __('virtpanel::manage.share_revoke') : __('virtpanel::manage.share_cancel_invite') }}
                        </x-button.danger>
                    </div>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('virtpanel::manage.share_none') }}</p>
            @endforelse
        </x-virtpanel::card>
    </div>
</x-virtpanel::layout>
