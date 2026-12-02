@props(['server', 'service', 'consoleEnabled'])

@if(!$consoleEnabled)
    <div class="rounded-2xl border border-base/5 bg-background-secondary flex flex-col items-center gap-3 p-10 text-center">
        <div class="flex size-14 items-center justify-center rounded-2xl bg-background text-muted">
            <x-ri-terminal-box-line class="size-7" />
        </div>
        <h2 class="text-lg font-semibold">{{ __('proxmoxve::proxmoxve.console_disabled_title') }}</h2>
        <p class="max-w-md text-sm text-muted">{{ __('proxmoxve::proxmoxve.console_disabled_body') }}</p>
    </div>
@else
    @assets
        <script type="module">
            import RFB from 'https://cdn.jsdelivr.net/npm/@novnc/novnc@1/lib/rfb.js';
            window.NovncRFB = RFB;
            window.dispatchEvent(new Event('novnc-ready'));
        </script>
    @endassets

    <div
        class="space-y-4"
        x-data="pveConsole"
        x-on:pve-console-state.window="onState($event.detail)"
    >
        {{-- Toolbar --}}
        <div class="rounded-2xl border border-base/5 bg-background-secondary flex flex-wrap items-center gap-3 p-4">
            <span
                class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset"
                :class="{
                    'bg-inactive/10 text-muted ring-inactive/20': ['idle', 'disconnected'].includes(state),
                    'bg-info/10 text-info ring-info/20': state === 'connecting',
                    'bg-success/10 text-success ring-success/20': state === 'connected',
                    'bg-error/10 text-error ring-error/20': state === 'error',
                }"
            >
                <span class="relative flex size-2">
                    <span x-show="state === 'connecting' || state === 'connected'" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-current opacity-60"></span>
                    <span class="relative inline-flex size-2 rounded-full bg-current"></span>
                </span>
                <span x-text="stateLabel"></span>
            </span>

            <div class="ms-auto flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    x-show="['idle', 'disconnected', 'error'].includes(state)"
                    x-on:click="connect()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm font-semibold text-success transition-all duration-200 hover:bg-success/20 active:scale-[0.98]"
                >
                    <x-ri-play-line class="size-4" />
                    <span x-text="state === 'idle' ? @js(__('proxmoxve::proxmoxve.console_connect')) : @js(__('proxmoxve::proxmoxve.console_reconnect'))"></span>
                </button>
                <button
                    type="button"
                    x-show="['connecting', 'connected'].includes(state)"
                    x-cloak
                    x-on:click="disconnect()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-error transition-all duration-200 hover:bg-error/20 active:scale-[0.98]"
                >
                    <x-ri-stop-line class="size-4" />
                    {{ __('proxmoxve::proxmoxve.console_disconnect') }}
                </button>
                <button
                    type="button"
                    x-show="state === 'connected'"
                    x-cloak
                    x-on:click="sendCad()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-base/5 bg-background px-3 py-2 text-sm font-semibold text-muted transition-all duration-200 hover:text-base active:scale-[0.98]"
                    title="{{ __('proxmoxve::proxmoxve.console_cad_hint') }}"
                >
                    <x-ri-keyboard-line class="size-4" />
                    {{ __('proxmoxve::proxmoxve.console_cad') }}
                </button>
                <button
                    type="button"
                    x-on:click="showClipboard = !showClipboard"
                    class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-sm font-semibold transition-all duration-200 active:scale-[0.98]"
                    :class="showClipboard ? 'border-primary/40 bg-primary/10 text-primary' : 'border-base/5 bg-background text-muted hover:text-base'"
                >
                    <x-ri-clipboard-line class="size-4" />
                    {{ __('proxmoxve::proxmoxve.console_clipboard') }}
                </button>
                <button
                    type="button"
                    x-on:click="goFullscreen()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-base/5 bg-background px-3 py-2 text-sm font-semibold text-muted transition-all duration-200 hover:text-base active:scale-[0.98]"
                    title="{{ __('proxmoxve::proxmoxve.console_fullscreen') }}"
                >
                    <x-ri-fullscreen-line class="size-4" />
                    <span class="hidden sm:inline">{{ __('proxmoxve::proxmoxve.console_fullscreen') }}</span>
                </button>
                <a
                    href="{{ route('proxmoxve.console-popup', $service) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-base/5 bg-background px-3 py-2 text-sm font-semibold text-muted transition-all duration-200 hover:text-base active:scale-[0.98]"
                    title="{{ __('proxmoxve::proxmoxve.console_popup') }}"
                >
                    <x-ri-external-link-line class="size-4" />
                    <span class="hidden sm:inline">{{ __('proxmoxve::proxmoxve.console_popup') }}</span>
                </a>
            </div>
        </div>

        {{-- Clipboard paste box --}}
        <div x-show="showClipboard" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="rounded-2xl border border-base/5 bg-background-secondary p-4">
            <label class="mb-2 block text-sm font-medium">{{ __('proxmoxve::proxmoxve.console_clipboard_hint') }}</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <textarea
                    x-model="clipboardText"
                    rows="2"
                    class="w-full rounded-lg border border-base/5 bg-background px-3 py-2 font-mono text-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary/30"
                    placeholder="{{ __('proxmoxve::proxmoxve.console_clipboard_placeholder') }}"
                ></textarea>
                <button
                    type="button"
                    x-on:click="pasteClipboard()"
                    :disabled="!clipboardText || state !== 'connected'"
                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-inverted transition-all duration-200 hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40 active:scale-[0.98]"
                >
                    <x-ri-arrow-right-line class="size-4" />
                    {{ __('proxmoxve::proxmoxve.console_clipboard_send') }}
                </button>
            </div>
        </div>

        {{-- Console shell --}}
        <div id="pve-console-shell" class="relative overflow-hidden rounded-xl border border-base/5 bg-black shadow-2xl" style="height: min(72vh, 900px);">
            <div wire:ignore id="pve-console-screen" class="absolute inset-0"></div>

            <div
                x-show="state !== 'connected'"
                x-cloak
                class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-4 bg-black/85 p-6 text-center"
            >
                <template x-if="state === 'connecting'">
                    <div class="flex flex-col items-center gap-4">
                        <x-ri-loader-5-fill class="size-10 animate-spin text-white/70" />
                        <p class="text-sm font-medium text-white/80">{{ __('proxmoxve::proxmoxve.console_state_connecting') }}…</p>
                    </div>
                </template>
                <template x-if="state === 'idle'">
                    <div class="flex flex-col items-center gap-4">
                        <div class="flex size-16 items-center justify-center rounded-2xl bg-white/5 text-white/60">
                            <x-ri-computer-line class="size-8" />
                        </div>
                        <div>
                            <p class="font-semibold text-white">{{ __('proxmoxve::proxmoxve.console_idle_title') }}</p>
                            <p class="mt-1 max-w-sm text-sm text-white/60">{{ __('proxmoxve::proxmoxve.console_idle_body') }}</p>
                        </div>
                        <button
                            type="button"
                            x-on:click="connect()"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-inverted transition-all duration-200 hover:opacity-90 active:scale-[0.98]"
                        >
                            <x-ri-play-line class="size-4" />
                            {{ __('proxmoxve::proxmoxve.console_connect') }}
                        </button>
                    </div>
                </template>
                <template x-if="state === 'disconnected'">
                    <div class="flex flex-col items-center gap-4">
                        <div class="flex size-16 items-center justify-center rounded-2xl bg-white/5 text-white/60">
                            <x-ri-terminal-box-line class="size-8" />
                        </div>
                        <div>
                            <p class="font-semibold text-white">{{ __('proxmoxve::proxmoxve.console_state_disconnected') }}</p>
                            <p class="mt-1 max-w-sm text-sm text-white/60">{{ __('proxmoxve::proxmoxve.console_disconnected_body') }}</p>
                        </div>
                        <button
                            type="button"
                            x-on:click="connect()"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-inverted transition-all duration-200 hover:opacity-90 active:scale-[0.98]"
                        >
                            <x-ri-refresh-line class="size-4" />
                            {{ __('proxmoxve::proxmoxve.console_reconnect') }}
                        </button>
                    </div>
                </template>
                <template x-if="state === 'error'">
                    <div class="flex flex-col items-center gap-4">
                        <div class="flex size-16 items-center justify-center rounded-2xl bg-error/10 text-error">
                            <x-ri-error-warning-line class="size-8" />
                        </div>
                        <div>
                            <p class="font-semibold text-white">{{ __('proxmoxve::proxmoxve.console_state_error') }}</p>
                            <p class="mt-1 max-w-sm text-sm text-white/60" x-text="stateMessage || @js(__('proxmoxve::proxmoxve.console_closed_dirty'))"></p>
                        </div>
                        <button
                            type="button"
                            x-on:click="connect()"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-inverted transition-all duration-200 hover:opacity-90 active:scale-[0.98]"
                        >
                            <x-ri-refresh-line class="size-4" />
                            {{ __('proxmoxve::proxmoxve.retry') }}
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <p class="flex items-center gap-2 text-xs text-muted">
            <x-ri-information-line class="size-4 shrink-0" />
            {{ __('proxmoxve::proxmoxve.console_note') }}
        </p>
    </div>

    @script
        <script>
            let rfb = null;
            let session = null;
            const screenEl = document.getElementById('pve-console-screen');

            const setState = (state, message = '') => window.dispatchEvent(
                new CustomEvent('pve-console-state', { detail: { state, message } })
            );

            Alpine.data('pveConsole', () => ({
                state: 'idle',
                stateMessage: '',
                clipboardText: '',
                showClipboard: false,

                get stateLabel() {
                    return {
                        idle: @js(__('proxmoxve::proxmoxve.console_state_disconnected')),
                        connecting: @js(__('proxmoxve::proxmoxve.console_state_connecting')),
                        connected: @js(__('proxmoxve::proxmoxve.console_state_connected')),
                        disconnected: @js(__('proxmoxve::proxmoxve.console_state_disconnected')),
                        error: @js(__('proxmoxve::proxmoxve.console_state_error')),
                    }[this.state] ?? this.state;
                },

                onState(detail) {
                    this.state = detail.state;
                    this.stateMessage = detail.message || '';
                },

                connect() {
                    if (!window.NovncRFB) {
                        this.onState({ state: 'error', message: @js(__('proxmoxve::proxmoxve.console_lib_loading')) });
                        return;
                    }
                    this.onState({ state: 'connecting' });
                    $wire.call('connect');
                },

                disconnect() {
                    try { rfb?.disconnect(); } catch (e) { /* already gone */ }
                },

                sendCad() {
                    try { rfb?.sendCtrlAltDel(); } catch (e) { /* no active session */ }
                },

                pasteClipboard() {
                    if (!rfb || !this.clipboardText) return;
                    try {
                        rfb.clipboardPasteFrom(this.clipboardText);
                        this.clipboardText = '';
                        this.showClipboard = false;
                    } catch (e) { /* session dropped mid-paste */ }
                },

                goFullscreen() {
                    const shell = document.getElementById('pve-console-shell');
                    if (document.fullscreenElement) {
                        document.exitFullscreen();
                    } else {
                        shell?.requestFullscreen?.();
                    }
                },

            }));

            $wire.on('proxmoxve:console-session', ({ wsUrl, password }) => {
                session = { wsUrl, password };

                try {
                    if (rfb) {
                        try { rfb.disconnect(); } catch (e) { /* stale session */ }
                        rfb = null;
                    }

                    rfb = new window.NovncRFB(screenEl, wsUrl, { credentials: { password } });
                    rfb.scaleViewport = true;

                    rfb.addEventListener('connect', () => setState('connected'));
                    rfb.addEventListener('disconnect', (event) => {
                        rfb = null;
                        setState(
                            event.detail.clean ? 'disconnected' : 'error',
                            event.detail.clean ? '' : @js(__('proxmoxve::proxmoxve.console_closed_dirty'))
                        );
                    });
                    rfb.addEventListener('securityfailure', (event) => {
                        setState('error', @js(__('proxmoxve::proxmoxve.console_security_failed')) + ' (' + event.detail.status + ')');
                    });
                    rfb.addEventListener('credentialsrequired', () => {
                        if (rfb && session) rfb.sendCredentials({ password: session.password });
                    });
                } catch (error) {
                    console.error(error);
                    setState('error', @js(__('proxmoxve::proxmoxve.console_start_failed')));
                }
            });

            $wire.on('proxmoxve:console-session-failed', () => {
                setState('error', @js(__('proxmoxve::proxmoxve.console_start_failed')));
            });

            // Tear the session down when SPA-navigating away from this page.
            document.addEventListener('livewire:navigating', () => {
                try { rfb?.disconnect(); } catch (e) { /* already gone */ }
            }, { once: true });
        </script>
    @endscript
@endif
