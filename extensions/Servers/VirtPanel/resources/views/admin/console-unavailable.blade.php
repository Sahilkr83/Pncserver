<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('virtpanel::virtpanel.console') }} · {{ $server->hostname }}</title>
    @vite(['themes/' . config('settings.theme') . '/js/app.js', 'themes/' . config('settings.theme') . '/css/app.css'], config('settings.theme'))
</head>
<body class="bg-black text-white antialiased">
    <div class="flex h-screen w-screen items-center justify-center p-6">
        <div class="max-w-lg space-y-3 rounded-2xl border border-base/10 bg-background-secondary p-8 text-center">
            <h1 class="text-lg font-semibold">{{ $title }}</h1>
            <p class="text-sm text-muted">{{ $body }}</p>
            <p class="text-xs text-muted">{{ $server->hostname }} · VMID {{ $server->vmid }}</p>
        </div>
    </div>
</body>
</html>
