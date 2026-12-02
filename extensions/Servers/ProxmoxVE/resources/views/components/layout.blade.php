@props(['server', 'service'])

@php
    $cluster = $server->cluster;
    $productSettings = $service->product->settings->pluck('value', 'key');
    $reinstallInProgress = request()->livewireRoute() === 'proxmoxve.reinstall'
        && \Illuminate\Support\Facades\Cache::has(\Paymenter\Extensions\Servers\ProxmoxVE\Jobs\ReinstallServerJob::cacheKey($server->id));

    $tabs = [
        ['route' => 'proxmoxve.overview', 'label' => __('proxmoxve::proxmoxve.overview'), 'icon' => 'ri-dashboard-line'],
        ['route' => 'proxmoxve.console', 'label' => __('proxmoxve::proxmoxve.console'), 'icon' => 'ri-terminal-box-line', 'hidden' => !$cluster->console_enabled || !$cluster->feature('console')],
        ['route' => 'proxmoxve.graphs', 'label' => __('proxmoxve::proxmoxve.graphs'), 'icon' => 'ri-line-chart-line', 'hidden' => !$cluster->feature('graphs')],
        ['route' => 'proxmoxve.backups', 'label' => __('proxmoxve::proxmoxve.backups'), 'icon' => 'ri-safe-2-line', 'hidden' => !$cluster->feature('backups') || (int) ($productSettings['backups'] ?? 0) <= 0],
        ['route' => 'proxmoxve.snapshots', 'label' => __('proxmoxve::proxmoxve.snapshots'), 'icon' => 'ri-camera-lens-line', 'hidden' => !$cluster->feature('snapshots') || (int) ($productSettings['snapshots'] ?? 0) <= 0],
        ['route' => 'proxmoxve.network', 'label' => __('proxmoxve::proxmoxve.network'), 'icon' => 'ri-global-line', 'hidden' => !$cluster->feature('network_view')],
        ['route' => 'proxmoxve.firewall', 'label' => __('proxmoxve::proxmoxve.firewall'), 'icon' => 'ri-shield-check-line', 'hidden' => !$cluster->feature('firewall')],
        ['route' => 'proxmoxve.reinstall', 'label' => __('proxmoxve::proxmoxve.reinstall'), 'icon' => 'ri-install-line', 'hidden' => !$cluster->feature('reinstall')],
        ['route' => 'proxmoxve.settings', 'label' => __('proxmoxve::proxmoxve.settings'), 'icon' => 'ri-settings-3-line'],
        ['route' => 'proxmoxve.tasks', 'label' => __('proxmoxve::proxmoxve.tasks'), 'icon' => 'ri-history-line', 'hidden' => !$cluster->feature('task_log')],
    ];

    $visibleTabs = array_values(array_filter($tabs, fn ($tab) => empty($tab['hidden'])));
@endphp

<style>
    @keyframes pve-fade-up {
        from { opacity: 0; transform: translateY(12px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .pve-fade-up { animation: pve-fade-up 0.45s cubic-bezier(0.16, 1, 0.3, 1) both; }
    .pve-stagger > * { animation: pve-fade-up 0.45s cubic-bezier(0.16, 1, 0.3, 1) both; }
    .pve-stagger > *:nth-child(1) { animation-delay: 0.03s; }
    .pve-stagger > *:nth-child(2) { animation-delay: 0.06s; }
    .pve-stagger > *:nth-child(3) { animation-delay: 0.09s; }
    .pve-stagger > *:nth-child(4) { animation-delay: 0.12s; }
    .pve-stagger > *:nth-child(5) { animation-delay: 0.15s; }
    .pve-stagger > *:nth-child(6) { animation-delay: 0.18s; }
    .pve-stagger > *:nth-child(7) { animation-delay: 0.21s; }
    .pve-stagger > *:nth-child(8) { animation-delay: 0.24s; }
    .pve-stagger > *:nth-child(9) { animation-delay: 0.27s; }
    .pve-stagger > *:nth-child(10) { animation-delay: 0.30s; }

    .pve-scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
    .pve-scrollbar-hide::-webkit-scrollbar { display: none; }

    .pve-progress-fill { transition: width 0.7s cubic-bezier(0.16, 1, 0.3, 1); }

    @keyframes pve-shimmer {
        0% { background-position: -200% 0; }
        100% { background-position: 200% 0; }
    }
    .pve-shimmer {
        background: linear-gradient(90deg, hsl(var(--color-base) / 0.08) 0%, hsl(var(--color-base) / 0.14) 50%, hsl(var(--color-base) / 0.08) 100%);
        background-size: 200% 100%;
        animation: pve-shimmer 2s linear infinite;
    }

    .pve-card {
        border-radius: 1.25rem;
        border: 1px solid hsl(var(--color-base) / 0.03);
        background: linear-gradient(180deg, hsl(var(--color-background-secondary)) 0%, hsl(var(--color-background-secondary) / 0.85) 100%);
        padding: 1.25rem;
        box-shadow: 0 2px 8px -2px hsl(var(--color-base) / 0.04);
        transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
    }
    @media (min-width: 1024px) {
        .pve-card { padding: 1.5rem; }
    }
    .pve-card:hover {
        border-color: hsl(var(--color-base) / 0.06);
        box-shadow: 0 8px 24px -4px hsl(var(--color-base) / 0.06);
    }

    .pve-tab-active {
        background: hsl(var(--color-primary));
        color: hsl(var(--color-inverted, 0 0% 100%));
        box-shadow: 0 2px 8px -2px hsl(var(--color-primary) / 0.35);
    }
    .dark .pve-tab-active {
        color: #ffffff;
    }
    .pve-tab-inactive {
        color: hsl(var(--color-muted));
    }
    .dark .pve-tab-inactive {
        color: hsl(var(--color-base) / 0.85);
    }
    .pve-tab-inactive:hover {
        background: hsl(var(--color-base) / 0.06);
        color: hsl(var(--color-base));
    }
    .dark .pve-tab-inactive:hover {
        color: hsl(var(--color-inverted, 0 0% 100%));
    }
    .pve-tab-inactive:active {
        transform: translateY(1px);
    }

    .pve-section-header {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: hsl(var(--color-muted));
    }
    .pve-section-header::before {
        content: '';
        display: block;
        width: 3px;
        height: 14px;
        border-radius: 9999px;
        background: hsl(var(--color-primary));
        opacity: 0.8;
    }

    .pve-icon-badge {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 0.75rem;
        background: hsl(var(--color-primary) / 0.1);
        color: hsl(var(--color-primary));
        transition: transform 0.2s ease, background-color 0.2s ease;
    }
    .pve-icon-badge:hover { transform: scale(1.05); }
</style>

<div class="py-6 px-4 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-5">
        {{-- Header --}}
        <div class="pve-fade-up relative overflow-hidden rounded-3xl bg-background-secondary p-6 lg:p-8 shadow-[0_4px_20px_-4px_hsl(var(--color-base)/0.06)]">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,hsl(var(--color-primary)/0.06),transparent_50%)]"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 items-center gap-5">
                    <div class="hidden size-14 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-primary/20 sm:flex">
                        <x-ri-server-line class="size-7" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-3">
                            <h1 class="text-2xl font-semibold tracking-tight text-base dark:text-white lg:text-3xl">{{ $server->hostname }}</h1>
                            <x-proxmoxve::status-badge :status="$server->status" :pulse="in_array($server->status, ['active', 'running', 'installing'])">
                                {{ ucfirst($server->status) }}
                            </x-proxmoxve::status-badge>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-muted dark:text-white/70">
                            <span class="inline-flex items-center gap-1.5">
                                <x-ri-cpu-line class="size-4 opacity-70" />
                                <span>VMID</span>
                                <span class="font-medium text-base dark:text-white/95">{{ $server->vmid }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <x-ri-server-line class="size-4 opacity-70" />
                                <span>{{ __('proxmoxve::proxmoxve.node') }}</span>
                                <span class="font-medium text-base dark:text-white/95">{{ $server->node }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <x-ri-stack-line class="size-4 opacity-70" />
                                <span>{{ __('proxmoxve::proxmoxve.cluster') }}</span>
                                <span class="font-medium text-base dark:text-white/95">{{ $cluster->name }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                @if($cluster->console_enabled && $cluster->feature('console'))
                    <a
                        href="{{ route('proxmoxve.console-popup', $service) }}"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-inverted shadow-lg shadow-primary/25 transition-all duration-200 hover:bg-primary/90 hover:shadow-xl hover:shadow-primary/30 active:scale-[0.98]"
                    >
                        <x-ri-terminal-box-line class="size-4" />
                        {{ __('proxmoxve::proxmoxve.console') }}
                        <x-ri-external-link-line class="size-3.5 opacity-70" />
                    </a>
                @endif
            </div>
        </div>

        @if($server->status === 'suspended')
            <div class="rounded-2xl border border-error/20 bg-error/5 p-10 text-center space-y-4">
                <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-error/10 text-error">
                    <x-ri-forbid-line class="size-7" />
                </div>
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-base">{{ __('proxmoxve::proxmoxve.suspended_title') }}</h2>
                    <p class="mx-auto max-w-md text-muted">{{ __('proxmoxve::proxmoxve.suspended_body') }}</p>
                </div>
            </div>
        @elseif($server->status === 'installing' && !$reinstallInProgress)
            <div class="rounded-2xl border border-warning/20 bg-warning/5 p-10 text-center space-y-4" wire:poll.5s>
                <x-ri-loader-5-fill class="mx-auto size-8 animate-spin text-primary" />
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-base">{{ __('proxmoxve::proxmoxve.installing_title') }}</h2>
                    <p class="mx-auto max-w-md text-muted">{{ __('proxmoxve::proxmoxve.installing_body') }}</p>
                </div>
            </div>
        @else
            {{-- Tabs --}}
            <nav class="pve-fade-up" aria-label="Server management">
                <div class="pve-scrollbar-hide flex items-center gap-1 overflow-x-auto rounded-2xl bg-background-secondary p-1.5 shadow-[0_2px_8px_-2px_hsl(var(--color-base)/0.04)]">
                    @foreach($visibleTabs as $tab)
                        @php
                            $isActive = request()->routeIs($tab['route']);
                            $url = !empty($tab['popup']) ? route('proxmoxve.console-popup', $service) : route($tab['route'], $service);
                            $target = !empty($tab['popup']) ? '_blank' : null;
                        @endphp
                        <a
                            href="{{ $url }}"
                            @if($target) target="{{ $target }}" rel="noopener" @else wire:navigate @endif
                            @class([
                                'group flex shrink-0 items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-medium whitespace-nowrap transition-all duration-200',
                                'pve-tab-active' => $isActive,
                                'pve-tab-inactive' => !$isActive,
                            ])
                        >
                            <x-dynamic-component :component="$tab['icon']" class="size-4 transition-colors" />
                            {{ $tab['label'] }}
                            @if(!empty($tab['popup']))
                                <x-ri-external-link-line class="size-3.5 opacity-70" />
                            @endif
                        </a>
                    @endforeach
                </div>
            </nav>

            {{-- Page content --}}
            <div class="pve-stagger space-y-6">
                {{ $slot }}
            </div>
        @endif
    </div>
</div>
