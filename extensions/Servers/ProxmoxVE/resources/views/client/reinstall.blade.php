<x-proxmoxve::layout :server="$server" :service="$service">
    <div class="space-y-6">

        @if($reinstalling)
            @php
                $steps = [
                    'stopping' => __('proxmoxve::manage.reinstall_step_stopping'),
                    'destroying' => __('proxmoxve::manage.reinstall_step_destroying'),
                    'cloning' => __('proxmoxve::manage.reinstall_step_cloning'),
                    'configuring' => __('proxmoxve::manage.reinstall_step_configuring'),
                    'starting' => __('proxmoxve::manage.reinstall_step_starting'),
                ];
                $currentIndex = array_search($progressStep, array_keys($steps), true);
                $currentIndex = $currentIndex === false ? 0 : $currentIndex;
            @endphp
            <x-proxmoxve::card :title="__('proxmoxve::manage.reinstall_progress_title')" icon="ri-loader-5-line" wire:poll.3s="pollReinstall">
                <div class="space-y-1">
                    @foreach($steps as $key => $label)
                        <div class="flex items-center gap-3 py-1">
                            @if($loop->index < $currentIndex)
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-success/10 p-1 text-success">
                                    <x-ri-check-line class="size-4" />
                                </span>
                                <span class="text-sm text-muted">{{ $label }}</span>
                            @elseif($loop->index === $currentIndex)
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 p-1 text-primary">
                                    <x-ri-loader-5-line class="size-4 animate-spin" />
                                </span>
                                <span class="text-sm font-semibold text-base">{{ $label }}</span>
                            @else
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-base/5 p-1 text-muted">
                                    <span class="block size-4 text-center text-xs leading-4">{{ $loop->iteration }}</span>
                                </span>
                                <span class="text-sm text-muted">{{ $label }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-proxmoxve::card>

        @elseif($newPassword)
            <div class="rounded-2xl border border-success/20 bg-success/5 p-6 space-y-5">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-success/10 text-success">
                        <x-ri-checkbox-circle-line class="size-5" />
                    </div>
                    <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('proxmoxve::manage.reinstall_done_title') }}</h2>
                </div>

                <p class="text-sm text-muted">{{ __('proxmoxve::manage.reinstall_password_hint') }}</p>

                <div class="flex flex-col gap-3 justify-between rounded-xl border border-base/5 bg-background-secondary p-4 sm:flex-row sm:items-center"
                     x-data="{
                         password: @js($newPassword),
                         copied: false,
                         copy() {
                             if (navigator.clipboard) {
                                 navigator.clipboard.writeText(this.password).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000); });
                             } else {
                                 const ta = document.createElement('textarea');
                                 ta.value = this.password;
                                 document.body.appendChild(ta);
                                 ta.select();
                                 document.execCommand('copy');
                                 ta.remove();
                                 this.copied = true;
                                 setTimeout(() => this.copied = false, 2000);
                             }
                         }
                     }">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('proxmoxve::manage.reinstall_root_password') }}</p>
                        <p class="font-mono text-sm font-semibold break-all text-base" x-text="password"></p>
                    </div>
                    <x-button.secondary type="button" @click="copy()" class="w-full shrink-0 sm:w-auto">
                        <template x-if="!copied">
                            <span class="flex items-center gap-2"><x-ri-clipboard-line class="size-4" /> {{ __('proxmoxve::manage.copy') }}</span>
                        </template>
                        <template x-if="copied">
                            <span class="flex items-center gap-2"><x-ri-check-line class="size-4 text-success" /> {{ __('proxmoxve::manage.copied') }}</span>
                        </template>
                    </x-button.secondary>
                </div>

                <div class="flex items-start gap-2 text-xs text-warning">
                    <x-ri-error-warning-line class="size-4 shrink-0" />
                    <p>{{ __('proxmoxve::manage.reinstall_password_once') }}</p>
                </div>

                <div class="flex justify-end">
                    <x-button.primary wire:click="dismissPassword" class="w-full sm:w-auto">
                        {{ __('proxmoxve::manage.reinstall_password_dismiss') }}
                    </x-button.primary>
                </div>
            </div>

        @else
            @if($progressError)
                <div class="flex flex-wrap items-center gap-3 rounded-xl border border-error/20 bg-error/5 px-4 py-3 text-sm text-error">
                    <x-ri-error-warning-line class="size-5 shrink-0" />
                    <span class="flex-1">{{ $progressError }}</span>
                </div>
            @endif

            <x-proxmoxve::card>
                <div class="flex items-start gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-error/10 text-error">
                        <x-ri-error-warning-line class="size-5" />
                    </div>
                    <div class="space-y-3">
                        <h2 class="text-lg font-semibold tracking-tight text-base">{{ __('proxmoxve::manage.reinstall_warning_title') }}</h2>
                        <p class="text-sm text-muted">{{ __('proxmoxve::manage.reinstall_warning_body') }}</p>
                        <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
                            <li>{{ __('proxmoxve::manage.reinstall_warning_point_1') }}</li>
                            <li>{{ __('proxmoxve::manage.reinstall_warning_point_2') }}</li>
                            <li>{{ __('proxmoxve::manage.reinstall_warning_point_3') }}</li>
                        </ul>
                    </div>
                </div>
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::manage.reinstall_template_title')" icon="ri-stack-line">
                @error('templateId')
                    <p class="mb-3 text-xs text-error">{{ $message }}</p>
                @enderror

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                    @foreach($templates as $template)
                        <button type="button"
                                wire:click="$set('templateId', {{ $template['id'] }})"
                                @if(!$template['fits']) disabled @endif
                                @class([
                                    'rounded-xl border p-4 text-left transition duration-300',
                                    'border-primary ring-1 ring-primary bg-primary/[0.02]' => $templateId === $template['id'],
                                    'border-base/5 hover:border-primary cursor-pointer' => $templateId !== $template['id'] && $template['fits'],
                                    'border-base/5 opacity-60 grayscale cursor-not-allowed' => !$template['fits'],
                                ])>
                            <div class="flex items-center gap-3">
                                @if($template['icon'] && \Illuminate\Support\Str::startsWith($template['icon'], ['http://', 'https://']))
                                    <img src="{{ $template['icon'] }}" alt="" class="size-8 object-contain" loading="lazy" />
                                @else
                                    <div class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <x-ri-stack-line class="size-5" />
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-base">{{ $template['name'] }}</p>
                                    <p class="text-xs text-muted">{{ __('proxmoxve::manage.reinstall_min_disk', ['gb' => $template['min_disk_gb']]) }}</p>
                                </div>
                            </div>
                            @if($template['description'])
                                <p class="mt-2 text-xs text-muted">{{ $template['description'] }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                @if($template['current'])
                                    <span class="rounded-md bg-info/10 px-2 py-0.5 text-xs font-semibold text-info">{{ __('proxmoxve::manage.reinstall_current_template') }}</span>
                                @endif
                                @if(!$template['fits'])
                                    <span class="rounded-md bg-error/10 px-2 py-0.5 text-xs font-semibold text-error">
                                        {{ __('proxmoxve::manage.reinstall_disk_too_small', ['gb' => $currentDiskGb]) }}
                                    </span>
                                @endif
                            </div>
                        </button>
                    @endforeach
                </div>
                @if($templates === [])
                    <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base/10 px-4 py-10 text-center">
                        <div class="flex size-12 items-center justify-center rounded-full bg-base/5 text-muted">
                            <x-ri-stack-line class="size-6" />
                        </div>
                        <div>
                            <p class="text-sm font-medium text-base">{{ __('proxmoxve::manage.reinstall_no_templates') }}</p>
                        </div>
                    </div>
                @endif
            </x-proxmoxve::card>

            <x-proxmoxve::card :title="__('proxmoxve::manage.reinstall_confirm_title')" icon="ri-edit-line">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.input name="hostname" :label="__('proxmoxve::manage.reinstall_hostname')" wire:model="hostname"
                                  maxlength="63" autocomplete="off" required />
                    <x-form.input name="hostnameConfirm" :label="__('proxmoxve::manage.reinstall_confirm_label')"
                                  wire:model="hostnameConfirm" :placeholder="$server->hostname" autocomplete="off" required />
                </div>
                <p class="mt-3 text-xs text-muted">{{ __('proxmoxve::manage.reinstall_confirm_hint', ['hostname' => $server->hostname]) }}</p>

                <div class="mt-5 flex justify-end">
                    <x-button.danger wire:click="startReinstall" wire:loading.attr="disabled"
                                     :disabled="$templates === [] || $hostnameConfirm !== $server->hostname" class="w-full sm:w-auto">
                        <x-ri-refresh-line class="size-4" />
                        {{ __('proxmoxve::manage.reinstall_button') }}
                    </x-button.danger>
                </div>
            </x-proxmoxve::card>
        @endif
    </div>
</x-proxmoxve::layout>
