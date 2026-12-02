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
        <x-virtpanel::console-shell :server="$server" :service="$service" :consoleEnabled="$consoleEnabled" :relayConfigured="$consoleRelayConfigured" />
    </div>
    @livewireScripts
</body>
</html>
