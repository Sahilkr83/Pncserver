<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('virtpanel::virtpanel.console') }} · {{ $server->hostname }}</title>
    @livewireStyles
    @vite(['themes/' . config('settings.theme') . '/js/app.js', 'themes/' . config('settings.theme') . '/css/app.css'], config('settings.theme'))
    <style>
        html, body { height: 100%; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-black text-white antialiased">
    <div class="h-screen w-screen p-3 sm:p-4">
        <div
            class="space-y-4"
            x-data="pveAdminConsole"
            x-init="connect()"
        >
            <div class="rounded-xl border border-base/5 bg-background-secondary p-3 flex flex-wrap items-center gap-3">
                <span class="text-sm font-medium">{{ $server->hostname }}</span>
                <span class="ms-auto text-xs opacity-70" x-text="stateLabel"></span>
                <button type="button" x-on:click="disconnect()" class="text-xs px-2 py-1 rounded bg-error/20 text-error">Disconnect</button>
                <button type="button" x-on:click="goFullscreen()" class="text-xs px-2 py-1 rounded bg-base/20">Fullscreen</button>
            </div>

            <div id="pve-admin-console-shell" class="relative overflow-hidden rounded-xl border border-base/5 bg-black shadow-2xl" style="height: calc(100vh - 7rem);">
                <div wire:ignore id="pve-admin-console-screen" class="absolute inset-0"></div>
            </div>
        </div>
    </div>

    @livewireScripts
    <script type="module">
        import RFB from 'https://cdn.jsdelivr.net/npm/@novnc/novnc@1/core/rfb.js';

        let rfb = null;
        const screenEl = document.getElementById('pve-admin-console-screen');

        document.addEventListener('alpine:init', () => {
            Alpine.data('pveAdminConsole', () => ({
                state: 'connecting',

                get stateLabel() {
                    return this.state.charAt(0).toUpperCase() + this.state.slice(1);
                },

                connect() {
                    try {
                        rfb = new RFB(screenEl, @js($wsUrl), { credentials: { password: @js($password) } });
                        rfb.scaleViewport = true;

                        rfb.addEventListener('connect', () => this.state = 'connected');
                        rfb.addEventListener('disconnect', (event) => {
                            rfb = null;
                            this.state = event.detail.clean ? 'disconnected' : 'error';
                        });
                        rfb.addEventListener('securityfailure', () => this.state = 'security failure');
                        rfb.addEventListener('credentialsrequired', () => {
                            if (rfb) rfb.sendCredentials({ password: @js($password) });
                        });
                    } catch (e) {
                        this.state = 'error';
                    }
                },

                disconnect() {
                    try { rfb?.disconnect(); } catch (e) {}
                },

                goFullscreen() {
                    const shell = document.getElementById('pve-admin-console-shell');
                    if (document.fullscreenElement) document.exitFullscreen();
                    else shell?.requestFullscreen?.();
                }
            }));
        });
    </script>
</body>
</html>
