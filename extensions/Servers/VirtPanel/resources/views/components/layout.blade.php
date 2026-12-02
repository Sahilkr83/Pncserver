@props(['server', 'service'])

@php
    $cluster = $server->cluster;
    $productSettings = $service->product->settings->pluck('value', 'key');
    $reinstallInProgress = request()->livewireRoute() === 'virtpanel.reinstall'
        && \Illuminate\Support\Facades\Cache::has(\Paymenter\Extensions\Servers\VirtPanel\Jobs\ReinstallServerJob::cacheKey($server->id));

    // Shared access: who is looking, and what the owner allowed them.
    $viewer = auth()->user();
    $isOwnerViewer = \Paymenter\Extensions\Servers\VirtPanel\Services\ShareService::isOwnerOrStaff($service, $viewer);

    $tabs = [
        ['route' => 'virtpanel.overview', 'label' => __('virtpanel::virtpanel.overview'), 'icon' => 'ri-dashboard-line'],
        ['route' => 'virtpanel.console', 'label' => __('virtpanel::virtpanel.console'), 'icon' => 'ri-terminal-box-line', 'hidden' => !$cluster->console_enabled || !$cluster->feature('console')],
        ['route' => 'virtpanel.graphs', 'label' => __('virtpanel::virtpanel.graphs'), 'icon' => 'ri-line-chart-line', 'hidden' => !$cluster->feature('graphs')],
        ['route' => 'virtpanel.backups', 'label' => __('virtpanel::virtpanel.backups'), 'icon' => 'ri-safe-2-line', 'hidden' => !$cluster->feature('backups') || (int) ($productSettings['backups'] ?? 0) <= 0],
        ['route' => 'virtpanel.snapshots', 'label' => __('virtpanel::virtpanel.snapshots'), 'icon' => 'ri-camera-lens-line', 'hidden' => !$cluster->feature('snapshots') || (int) ($productSettings['snapshots'] ?? 0) <= 0],
        ['route' => 'virtpanel.network', 'label' => __('virtpanel::virtpanel.network'), 'icon' => 'ri-global-line', 'hidden' => !$cluster->feature('network_view')],
        ['route' => 'virtpanel.traffic', 'label' => __('virtpanel::virtpanel.traffic'), 'icon' => 'ri-exchange-line', 'hidden' => !$cluster->feature('traffic')],
        ['route' => 'virtpanel.alerts', 'label' => __('virtpanel::virtpanel.alerts'), 'icon' => 'ri-notification-3-line', 'hidden' => !$cluster->feature('alerts')],
        ['route' => 'virtpanel.firewall', 'label' => __('virtpanel::virtpanel.firewall'), 'icon' => 'ri-shield-check-line', 'hidden' => !$cluster->feature('firewall')],
        ['route' => 'virtpanel.reinstall', 'label' => __('virtpanel::virtpanel.reinstall'), 'icon' => 'ri-install-line', 'hidden' => !$cluster->feature('reinstall')],
        ['route' => 'virtpanel.settings', 'label' => __('virtpanel::virtpanel.settings'), 'icon' => 'ri-settings-3-line'],
        ['route' => 'virtpanel.tasks', 'label' => __('virtpanel::virtpanel.tasks'), 'icon' => 'ri-history-line', 'hidden' => !$cluster->feature('task_log')],
        ['route' => 'virtpanel.access', 'label' => __('virtpanel::virtpanel.access'), 'icon' => 'ri-team-line', 'hidden' => !$cluster->feature('sharing') || !$isOwnerViewer],
    ];

    // A shared user only sees the tabs the owner ticked.
    $tabPermissions = [
        'virtpanel.console' => 'console', 'virtpanel.graphs' => 'graphs', 'virtpanel.backups' => 'backups',
        'virtpanel.snapshots' => 'snapshots', 'virtpanel.network' => 'network', 'virtpanel.traffic' => 'traffic',
        'virtpanel.alerts' => 'alerts', 'virtpanel.firewall' => 'firewall', 'virtpanel.reinstall' => 'reinstall',
        'virtpanel.settings' => 'settings', 'virtpanel.tasks' => 'tasks',
    ];
    $tabs = array_map(function ($tab) use ($tabPermissions, $service, $viewer) {
        if (isset($tabPermissions[$tab['route']]) && !\Paymenter\Extensions\Servers\VirtPanel\Services\ShareService::can($service, $viewer, $tabPermissions[$tab['route']])) {
            $tab['hidden'] = true;
        }

        return $tab;
    }, $tabs);

    $visibleTabs = array_values(array_filter($tabs, fn ($tab) => empty($tab['hidden'])));
@endphp

{{-- Single root element so Livewire's wire:id lands on a wrapper that
     contains the page content. A bare <style> first-node root made the
     page div a sibling of [wire:id], so $wire inside buttons (confirm
     callbacks) resolved to no component and power requests 500'd. --}}
<div>
<x-virtpanel::theme />
<style>
    /* ───────── VirtPanel client shell ─────────
       Colours / radius come from the virtpanel theme component, which reads the active
       Paymenter theme's own variables. The shell adds layout only, so it adopts
       whatever theme (and light/dark mode) is running. */
    .vp-app {
        position: relative;
        margin: 0 auto;
        max-width: 100%;
        padding: 0;
        background: transparent;
        color: var(--vp-text);
    }

    .vp-shell { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1024px) { .vp-shell { grid-template-columns: 15rem minmax(0, 1fr); align-items: start; } }

    /* Sidebar */
    .vp-side { display: flex; flex-direction: column; gap: 1rem; }
    @media (min-width: 1024px) { .vp-side { position: sticky; top: calc(var(--vp-header, 0px) + 1rem); min-height: 32rem; } }
    .vp-nav { display: flex; flex-direction: column; gap: .125rem; }
    .vp-nav a {
        position: relative; display: flex; flex-shrink: 0; align-items: center; gap: .75rem;
        padding: .7rem .9rem; border-radius: var(--vp-radius-sm); white-space: nowrap;
        font-size: .9375rem; font-weight: 500; color: var(--vp-muted);
        transition: background-color .15s ease, color .15s ease;
    }
    .vp-nav a svg { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    .vp-nav a:hover { background: var(--vp-surface); color: var(--vp-text); }
    .vp-nav a:focus-visible { outline: 2px solid var(--vp-accent); outline-offset: 2px; }
    .vp-nav a.is-active { background: var(--vp-accent-soft); color: var(--vp-accent-text); font-weight: 600; }
    .vp-nav a.is-active::before {
        content: ''; position: absolute; left: 0; top: .55rem; bottom: .55rem; width: 3px;
        border-radius: 3px; background: var(--vp-accent);
    }

    .vp-help {
        display: none; margin-top: auto; padding: 1rem; border-radius: 1rem;
        background: var(--vp-surface); border: 1px solid var(--vp-border);
        font-size: .8125rem; color: var(--vp-muted); line-height: 1.45;
    }
    .vp-help strong { display: block; margin: .35rem 0 .15rem; font-size: .9375rem; color: var(--vp-text); }
    .vp-help a { color: var(--vp-accent-text); font-weight: 600; }
    .vp-help svg { width: 1.5rem; height: 1.5rem; color: var(--vp-accent); }
    @media (min-width: 1024px) { .vp-help { display: block; } }

    /* Main column */
    .vp-main { display: flex; flex-direction: column; gap: 1.25rem; min-width: 0; }
    .vp-crumbs { display: flex; align-items: center; gap: .5rem; font-size: .9375rem; color: var(--vp-muted); }
    .vp-crumbs a { color: var(--vp-muted); }
    .vp-crumbs a:hover { color: var(--vp-text); }
    .vp-crumbs svg { width: 1.125rem; height: 1.125rem; }
    .vp-crumbs b { font-weight: 600; color: var(--vp-accent-text); }

    /* Cards */
    .pve-card, .vp-card {
        background: var(--vp-surface);
        border: 1px solid var(--vp-border);
        border-radius: var(--vp-radius);
        padding: 1.25rem;
        box-shadow: var(--vp-shadow);
        transition: none;
    }
    .pve-card:hover { border-color: var(--vp-border); box-shadow: var(--vp-shadow); }
    @media (min-width: 1024px) { .pve-card, .vp-card { padding: 1.5rem; } }

    .vp-tile {
        display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
        width: 2.5rem; height: 2.5rem; border-radius: var(--vp-radius-sm);
        background: var(--vp-accent-soft); color: var(--vp-accent-text);
    }
    .vp-tile svg { width: 1.25rem; height: 1.25rem; }
    .vp-tile-lg { width: 4rem; height: 4rem; border-radius: 1rem; }
    .vp-tile-lg svg { width: 2rem; height: 2rem; }
    .vp-hdr-icon { display: none; }
    @media (min-width: 640px) { .vp-hdr-icon { display: inline-flex; } }

    .vp-chip {
        display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .7rem;
        border-radius: .625rem; background: var(--vp-surface-2); border: 1px solid var(--vp-border);
        font-size: .8125rem; color: var(--vp-muted);
    }
    .vp-chip svg { width: 1rem; height: 1rem; }
    .vp-chip b { font-weight: 600; color: var(--vp-text); }

    .vp-console-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
        padding: .6rem 1rem; border-radius: var(--vp-radius-sm); font-size: .875rem; font-weight: 600;
        background: var(--vp-accent); color: var(--vp-on-accent);
        transition: filter .15s ease;
    }
    .vp-console-btn:hover { filter: brightness(1.08); }
    .vp-console-btn:focus-visible { outline: 2px solid var(--vp-accent); outline-offset: 2px; }

    .pve-scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
    .pve-scrollbar-hide::-webkit-scrollbar { display: none; }
    .pve-progress-fill { transition: width .7s cubic-bezier(.16, 1, .3, 1); }
    @keyframes pve-shimmer { 0% { background-position: -200% 0; } 100% { background-position: 200% 0; } }
    .pve-shimmer {
        background: linear-gradient(90deg, hsl(var(--color-base) / .08) 0%, hsl(var(--color-base) / .14) 50%, hsl(var(--color-base) / .08) 100%);
        background-size: 200% 100%; animation: pve-shimmer 2s linear infinite;
    }
    .pve-section-header { display: flex; align-items: center; gap: .5rem; font-size: .9375rem; font-weight: 600; color: var(--vp-text); }
    .pve-section-header::before { content: ''; display: block; width: 3px; height: 14px; border-radius: 9999px; background: var(--vp-accent); }
    .pve-icon-badge {
        display: flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem;
        border-radius: .75rem; background: var(--vp-accent-soft); color: var(--vp-accent-text);
    }
    /* Status badge */
    .vp-badge { display: inline-flex; align-items: center; gap: .5rem; padding: .3rem .75rem; border-radius: 9999px; font-size: .8125rem; font-weight: 600; }
    .vp-badge-success { background: var(--vp-ok-soft); color: var(--vp-ok-text); }
    .vp-badge-warning { background: var(--vp-warn-soft); color: var(--vp-warn-text); }
    .vp-badge-error { background: var(--vp-bad-soft); color: var(--vp-bad-text); }
    .vp-badge-neutral { background: var(--vp-surface-2); color: var(--vp-muted); }

    /* Copy button */
    .vp-copy { display: inline-flex; padding: .35rem; border-radius: .5rem; color: var(--vp-muted); transition: background-color .15s ease, color .15s ease; }
    .vp-copy:hover { background: var(--vp-surface-2); color: var(--vp-text); }
    .vp-copy:focus-visible { outline: 2px solid var(--vp-accent); outline-offset: 2px; }
    .vp-copy svg { width: 1rem; height: 1rem; }

    /* Power buttons */
    .vp-actions { display: flex; flex-wrap: wrap; gap: .6rem; }
    .vp-power {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
        flex: 1 1 7rem; padding: .7rem .9rem; border-radius: var(--vp-radius-sm); border: 1px solid var(--vp-border);
        background: var(--vp-neutral-btn); color: var(--vp-text);
        font-size: .9375rem; font-weight: 600; transition: filter .15s ease;
    }
    .vp-power svg { width: 1.125rem; height: 1.125rem; }
    .vp-power:hover:not(:disabled) { filter: brightness(.97); }
    .dark .vp-power:hover:not(:disabled) { filter: brightness(1.15); }
    .vp-power:active:not(:disabled) { transform: translateY(1px); }
    .vp-power:disabled { cursor: not-allowed; opacity: .45; }
    .vp-power:focus-visible { outline: 2px solid var(--vp-accent); outline-offset: 2px; }
    .vp-power-start { background: var(--vp-accent); border-color: var(--vp-accent); color: var(--vp-on-accent); }
    .vp-power-reset { background: var(--vp-reset-bg); border-color: transparent; color: var(--vp-reset-text); }
    .vp-power-stop { background: var(--vp-stop-bg); border-color: transparent; color: var(--vp-stop-text); }
    /* Highlighted power button colours (solid, readable in light and dark) */
    .vp-power-start { background: #16a34a; border-color: #16a34a; color: #fff; box-shadow: 0 2px 10px rgba(22, 163, 74, .35); }
    .vp-power-shutdown { background: #2563eb; border-color: #2563eb; color: #fff; box-shadow: 0 2px 10px rgba(37, 99, 235, .35); }
    .vp-power-reboot { background: #0891b2; border-color: #0891b2; color: #fff; box-shadow: 0 2px 10px rgba(8, 145, 178, .35); }
    .vp-power-reset { background: #ea580c; border-color: #ea580c; color: #fff; box-shadow: 0 2px 10px rgba(234, 88, 12, .35); }
    .vp-power-stop { background: #dc2626; border-color: #dc2626; color: #fff; box-shadow: 0 2px 10px rgba(220, 38, 38, .35); }
    .vp-power:disabled { box-shadow: none; }

    /* Usage bars */
    .vp-bar { height: .5rem; overflow: hidden; border-radius: 9999px; background: var(--vp-surface-2); border: 1px solid var(--vp-border); }
    .vp-bar > div { height: 100%; border-radius: 9999px; }
    .vp-bar-ok { background: var(--vp-accent); }
    .vp-bar-warn { background: var(--vp-warn); }
    .vp-bar-bad { background: var(--vp-bad); }

    /* Rows and outline button */
    .vp-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .7rem .8rem; border-radius: .75rem; border: 1px solid var(--vp-border); background: var(--vp-surface-2); }
    .vp-btn-outline {
        display: inline-flex; align-items: center; gap: .4rem; padding: .5rem .85rem; border-radius: .625rem;
        border: 1px solid var(--vp-accent); color: var(--vp-accent-text); background: var(--vp-accent-soft);
        font-size: .8125rem; font-weight: 600; transition: filter .15s ease;
    }
    .vp-btn-outline svg { width: 1rem; height: 1rem; }
    .vp-btn-outline:hover { filter: brightness(.97); }
    .dark .vp-btn-outline:hover { filter: brightness(1.15); }
    .vp-ipver { flex-shrink: 0; padding: .1rem .4rem; border-radius: .375rem; font-size: .6875rem; font-weight: 700; background: var(--vp-accent-soft); color: var(--vp-accent-text); }

    /* Specifications */
    .vp-specs { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); }
    @media (min-width: 640px) { .vp-specs { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .vp-spec { display: flex; align-items: center; gap: .9rem; padding: .85rem 1rem; }
    @media (min-width: 640px) { .vp-spec + .vp-spec { border-left: 1px solid var(--vp-border); } }
    .vp-spec svg { width: 2rem; height: 2rem; color: var(--vp-text); flex-shrink: 0; }
    .vp-spec small { display: block; font-size: .8125rem; color: var(--vp-muted); }
    .vp-spec strong { display: block; font-size: 1.125rem; font-weight: 700; color: var(--vp-text); }
    .vp-extra { display: grid; gap: .6rem; margin-top: 1rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    @media (min-width: 640px) { .vp-extra { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
    .vp-extra > div { padding: .65rem .8rem; border-radius: .75rem; background: var(--vp-surface-2); border: 1px solid var(--vp-border); min-width: 0; }
    .vp-extra small { display: block; font-size: .75rem; color: var(--vp-muted); }
    .vp-extra b { display: block; margin-top: .1rem; font-size: .875rem; font-weight: 600; color: var(--vp-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Usage grid: resource card + IP card */
    .vp-split { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1024px) { .vp-split { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); } }
    .vp-tiles { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 640px) { .vp-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

    /* 2.5.0 helpers — self-contained so the new pages never depend on utility classes the theme build may not ship */
    .vp-grid { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 640px) { .vp-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } .vp-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .vp-box { display: flex; flex-direction: column; gap: .75rem; padding: 1rem; border: 1px solid var(--vp-border); border-radius: .75rem; min-width: 0; }
    .vp-between { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem .75rem; }
    .vp-end { display: flex; justify-content: flex-end; }

    /* Bandwidth plans popup: always above the site header, scrolls inside itself */
    .vp-pop-wrap { position: fixed; inset: 0; z-index: 2147483000; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(2, 6, 23, .72); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); }
    .vp-pop { display: flex; flex-direction: column; width: 100%; max-width: 30rem; max-height: calc(100vh - 2rem); max-height: calc(100dvh - 2rem); overflow: hidden; border-radius: 1.25rem; background: var(--vp-surface); color: var(--vp-text); border: 1px solid var(--vp-border); box-shadow: 0 25px 60px rgba(0, 0, 0, .5); }
    .vp-pop-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 1.25rem 1.25rem 1rem; border-bottom: 1px solid var(--vp-border); }
    .vp-pop-head h3 { margin: 0; font-size: 1.125rem; font-weight: 700; line-height: 1.3; color: var(--vp-text); }
    .vp-pop-head p { margin: .25rem 0 0; font-size: .8125rem; line-height: 1.45; color: var(--vp-muted); }
    .vp-pop-x { flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border-radius: .75rem; border: 1px solid var(--vp-border); background: var(--vp-surface-2); color: var(--vp-text); cursor: pointer; }
    .vp-pop-x:hover { filter: brightness(1.15); }
    .vp-pop-x svg { width: 1.125rem; height: 1.125rem; }
    .vp-pop-body { display: flex; flex-direction: column; gap: .75rem; padding: 1rem 1.25rem; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
    .vp-pop-foot { padding: .85rem 1.25rem 1.1rem; border-top: 1px solid var(--vp-border); font-size: .75rem; line-height: 1.5; color: var(--vp-muted); }
    .vp-plan { display: flex; flex-direction: column; gap: .75rem; padding: 1rem; border-radius: 1rem; border: 1px solid var(--vp-border); background: var(--vp-surface-2); }
    .vp-plan-top { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .vp-plan-name { font-size: 1rem; font-weight: 700; color: var(--vp-text); overflow-wrap: anywhere; }
    .vp-plan-gb { flex-shrink: 0; padding: .25rem .65rem; border-radius: 999px; background: var(--vp-accent-soft); color: var(--vp-accent-text); font-size: .75rem; font-weight: 700; white-space: nowrap; }
    .vp-plan-price { display: flex; align-items: baseline; gap: .35rem; }
    .vp-plan-price strong { font-size: 1.625rem; font-weight: 800; line-height: 1.1; color: var(--vp-text); }
    .vp-plan-price span { font-size: .8125rem; color: var(--vp-muted); }
    .vp-plan-btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; width: 100%; padding: .7rem 1rem; border: 0; border-radius: .75rem; background: var(--vp-accent); color: var(--vp-on-accent); font-size: .9375rem; font-weight: 700; cursor: pointer; }
    .vp-plan-btn:hover { filter: brightness(1.08); }
    .vp-plan-btn:disabled { opacity: .6; cursor: wait; }
    .vp-plan-btn svg { width: 1.125rem; height: 1.125rem; }
    .vp-note { display: flex; align-items: flex-start; gap: .5rem; padding: .7rem .8rem; border-radius: .75rem; background: var(--vp-surface-2); color: var(--vp-muted); font-size: .75rem; line-height: 1.5; }
    .vp-note > svg { flex-shrink: 0; width: 1rem; height: 1rem; margin-top: .1rem; }
    .vp-stat { padding: .85rem 1rem; border-radius: .75rem; background: var(--vp-surface-2); min-width: 0; }
    .vp-stat small { display: block; font-size: .6875rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--vp-muted); }
    .vp-stat strong { display: block; margin-top: .2rem; font-size: .9375rem; font-weight: 600; color: var(--vp-text); overflow-wrap: anywhere; }
    .vp-btns { display: flex; flex-direction: column; gap: .5rem; }
    .vp-btns > * { width: 100%; justify-content: center; }
    @media (min-width: 640px) { .vp-btns { flex-direction: row-reverse; } .vp-btns > * { width: auto; } }
    .vp-chart { display: flex; align-items: flex-end; gap: 2px; height: 9rem; }
    .vp-chart > div { flex: 1 1 0; min-width: 0; border-radius: 3px 3px 0 0; }
    .vp-chart-axis { display: flex; justify-content: space-between; gap: .5rem; margin-top: .5rem; font-size: .6875rem; color: var(--vp-muted); }
    .vp-chart-axis span:nth-child(2) { display: none; }
    @media (min-width: 640px) { .vp-chart-axis span:nth-child(2) { display: inline; } .vp-chart { gap: 3px; } }
    .vp-alert-row { align-items: flex-start; flex-wrap: wrap; }
    .vp-alert-row > div { flex: 1 1 12rem; min-width: 0; overflow-wrap: anywhere; }
    .vp-big { font-size: 1.5rem; font-weight: 700; color: var(--vp-text); line-height: 1.2; overflow-wrap: anywhere; }
    .vp-big small { font-size: .875rem; font-weight: 500; color: var(--vp-muted); }
    .vp-ip-tags { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; min-width: 0; }
    .vp-tag { padding: .1rem .5rem; border-radius: .375rem; font-size: .6875rem; font-weight: 700; background: var(--vp-surface-2); color: var(--vp-muted); }


    /* Self-contained confirm dialog (does not depend on the theme's confirmation store) */
    .vp-modal { position: fixed; inset: 0; z-index: 100; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(0, 0, 0, .55); }
    .vp-modal-box { width: 100%; max-width: 26rem; padding: 1.5rem; background: var(--vp-surface); color: var(--vp-text); border: 1px solid var(--vp-border); border-radius: var(--vp-radius); box-shadow: var(--vp-shadow); }
    .vp-modal-box h2 { font-size: 1.125rem; font-weight: 600; }
    .vp-modal-box p { margin-top: .6rem; font-size: .9375rem; color: var(--vp-muted); line-height: 1.5; }
    .vp-modal-actions { display: flex; flex-direction: column-reverse; gap: .5rem; margin-top: 1.25rem; }
    @media (min-width: 640px) { .vp-modal-actions { flex-direction: row; justify-content: flex-end; } }
    .vp-modal-actions button { display: inline-flex; align-items: center; justify-content: center; padding: .6rem 1.1rem; border-radius: var(--vp-radius-sm); font-size: .875rem; font-weight: 600; cursor: pointer; }
    .vp-modal-actions button:disabled { opacity: .55; cursor: not-allowed; }
    .vp-modal-cancel { border: 1px solid var(--vp-border); background: var(--vp-surface-2); color: var(--vp-text); }
    .vp-modal-ok { border: 0; background: var(--vp-accent); color: var(--vp-on-accent); }

    [x-cloak] { display: none !important; }
    /* 2.7.0 — range tabs, stacked traffic chart, selectable cards */
    .vp-seg { display: inline-flex; max-width: 100%; padding: .25rem; gap: .25rem; border-radius: .75rem; background: var(--vp-surface-2); }
    .vp-seg button { padding: .4rem .9rem; border: 0; border-radius: .55rem; background: transparent; color: var(--vp-muted); font-size: .8125rem; font-weight: 600; cursor: pointer; }
    .vp-seg button.on { background: var(--vp-accent); color: var(--vp-on-accent); }
    .vp-col { flex: 1 1 0; min-width: 0; height: 100%; display: flex; align-items: flex-end; cursor: pointer; }
    .vp-stack { width: 100%; display: flex; flex-direction: column; border-radius: 3px 3px 0 0; overflow: hidden; }
    .vp-stack i { display: block; }
    .vp-legend { display: flex; flex-wrap: wrap; gap: .4rem 1rem; font-size: .75rem; color: var(--vp-muted); }
    .vp-legend i { display: inline-block; width: .65rem; height: .65rem; margin-right: .35rem; border-radius: 2px; vertical-align: -1px; }
    .vp-pick { position: relative; }
    .vp-pick-on { border-color: var(--vp-ok) !important; background: var(--vp-ok-soft) !important; box-shadow: 0 0 0 1px var(--vp-ok); }
    .vp-pick-check { position: absolute; top: .55rem; right: .55rem; width: 1.15rem; height: 1.15rem; color: var(--vp-ok); }

    /* 2.8.0 — phones: the section menu becomes a slide-in drawer */
    .vp-menu-btn { display: flex; align-items: center; gap: .65rem; width: 100%; padding: .65rem .95rem; border: 1px solid var(--vp-border); border-radius: .85rem; background: var(--vp-surface); color: var(--vp-text); font-size: .9375rem; font-weight: 600; cursor: pointer; }
    .vp-menu-btn svg { width: 1.3rem; height: 1.3rem; flex-shrink: 0; }
    .vp-menu-current { margin-left: auto; font-size: .8125rem; font-weight: 500; color: var(--vp-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .vp-drawer-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding-bottom: .85rem; margin-bottom: .25rem; border-bottom: 1px solid var(--vp-border); color: var(--vp-text); }
    .vp-drawer-head strong { min-width: 0; overflow-wrap: anywhere; font-size: 1rem; }
    .vp-drawer-close { flex-shrink: 0; padding: .35rem; border: 0; border-radius: .5rem; background: transparent; color: var(--vp-muted); cursor: pointer; }
    .vp-drawer-close svg { width: 1.4rem; height: 1.4rem; }
    .vp-scrim { position: fixed; inset: 0; z-index: 69; background: rgba(2, 6, 23, .55); }
    @media (max-width: 1023px) {
        .vp-side { position: fixed; top: 0; bottom: 0; left: 0; z-index: 70; width: min(19rem, 86vw); padding: 1.1rem; overflow-y: auto; background: var(--vp-surface); border-right: 1px solid var(--vp-border); box-shadow: 0 0 40px rgba(0, 0, 0, .35); transform: translateX(-104%); visibility: hidden; transition: transform .25s ease, visibility 0s linear .25s; }
        .vp-side.is-open { transform: none; visibility: visible; transition: transform .25s ease, visibility 0s; }
        .vp-nav a { padding: .8rem .9rem; font-size: 1rem; }
    }
    @media (min-width: 1024px) { .vp-menu-btn, .vp-scrim, .vp-drawer-head { display: none !important; } }

    @media (prefers-reduced-motion: reduce) { .pve-progress-fill, .pve-shimmer { transition: none; animation: none; } }
</style>

<div class="vp-app"
     x-data="{
        menuOpen: false,
        vpc: { open: false, loading: false, title: '', message: '', confirmText: 'OK', cancelText: 'Cancel', cb: null },
        vpConfirm(o) {
            this.vpc = { open: true, loading: false, title: o.title || '', message: o.message || '', confirmText: o.confirmText || 'OK', cancelText: o.cancelText || 'Cancel', cb: o.callback || null };
        },
        async vpRun() {
            this.vpc.loading = true;
            try { if (this.vpc.cb) { await this.vpc.cb(); } } finally { this.vpc.open = false; this.vpc.loading = false; }
        },
        vpFit() {
            const el = this.$root;
            el.style.paddingTop = '0px';
            const appTop = el.getBoundingClientRect().top + window.scrollY;
            let bottom = 0;
            document.querySelectorAll('header, nav, [aria-label=utility-bar], #announcement-banner').forEach((n) => {
                if (n.closest('.vp-app') || n.closest('aside')) { return; }
                const cs = getComputedStyle(n);
                if (cs.display === 'none' || cs.visibility === 'hidden') { return; }
                if (cs.position !== 'fixed' && cs.position !== 'sticky' && cs.position !== 'absolute') { return; }
                const r = n.getBoundingClientRect();
                if (r.height <= 0 || r.width < window.innerWidth * 0.5) { return; }
                const top = cs.position === 'absolute' ? r.top + window.scrollY : r.top;
                if (top > 120) { return; }
                bottom = Math.max(bottom, cs.position === 'absolute' ? r.bottom + window.scrollY : r.bottom);
            });
            el.style.paddingTop = Math.max(0, bottom + 12 - appTop) + 'px';
            el.style.setProperty('--vp-header', bottom + 'px');
        }
     }"
     x-init="vpFit(); setTimeout(() => vpFit(), 250); setTimeout(() => vpFit(), 1000); window.addEventListener('resize', () => vpFit()); document.addEventListener('livewire:navigated', () => vpFit())"
     x-on:keydown.escape.window="menuOpen = false" x-effect="document.body.style.overflow = (menuOpen && window.innerWidth < 1024) ? 'hidden' : ''">
    <div class="vp-modal" x-show="vpc.open" x-cloak x-transition.opacity role="dialog" aria-modal="true"
         x-on:keydown.escape.window="!vpc.loading && (vpc.open = false)"
         x-on:click.self="!vpc.loading && (vpc.open = false)">
        <div class="vp-modal-box">
            <h2 x-text="vpc.title"></h2>
            <p x-text="vpc.message"></p>
            <div class="vp-modal-actions">
                <button type="button" class="vp-modal-cancel" x-on:click="vpc.open = false" x-bind:disabled="vpc.loading" x-text="vpc.cancelText"></button>
                <button type="button" class="vp-modal-ok" x-on:click="vpRun()" x-bind:disabled="vpc.loading" x-text="vpc.loading ? '…' : vpc.confirmText"></button>
            </div>
        </div>
    </div>

    <div class="vp-shell">
        {{-- Phones: dark scrim behind the drawer --}}
        <div class="vp-scrim" x-show="menuOpen" x-cloak x-transition.opacity x-on:click="menuOpen = false"></div>

        {{-- Sidebar (a slide-in drawer on phones) --}}
        <aside class="vp-side" x-bind:class="{ 'is-open': menuOpen }">
            <div class="vp-drawer-head">
                <strong>{{ $server->hostname }}</strong>
                <button type="button" class="vp-drawer-close" x-on:click="menuOpen = false" aria-label="{{ __('virtpanel::virtpanel.menu_close') }}">
                    <x-ri-close-line />
                </button>
            </div>
            @if($server->status !== 'suspended' && !($server->status === 'installing' && !$reinstallInProgress))
                <nav class="vp-nav" aria-label="Server management">
                    @foreach($visibleTabs as $tab)
                        @php
                            $isActive = request()->routeIs($tab['route']);
                            $url = !empty($tab['popup']) ? route('virtpanel.console-popup', $service) : route($tab['route'], $service);
                            $target = !empty($tab['popup']) ? '_blank' : null;
                        @endphp
                        <a
                            href="{{ $url }}"
                            @if($target) target="{{ $target }}" rel="noopener" @else wire:navigate @endif
                            x-on:click="menuOpen = false"
                            @class(['is-active' => $isActive])
                            @if($isActive) aria-current="page" @endif
                        >
                            <x-dynamic-component :component="$tab['icon']" />
                            <span>{{ $tab['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif

            @php
                $helpUrl = \Illuminate\Support\Facades\Route::has('tickets.create')
                    ? route('tickets.create')
                    : (\Illuminate\Support\Facades\Route::has('tickets') ? route('tickets') : null);
            @endphp
            <div class="vp-help">
                <x-ri-shield-user-line />
                <strong>{{ __('virtpanel::virtpanel.help_title') }}</strong>
                @if($helpUrl)
                    <a href="{{ $helpUrl }}" wire:navigate>{{ __('virtpanel::virtpanel.help_body') }}</a>
                @else
                    {{ __('virtpanel::virtpanel.help_body') }}
                @endif
            </div>
        </aside>

        {{-- Main column --}}
        <div class="vp-main">
            @php($currentLabel = collect($visibleTabs)->first(fn ($t) => request()->routeIs($t['route']))['label'] ?? '')
            <button type="button" class="vp-menu-btn" x-on:click="menuOpen = true" aria-label="{{ __('virtpanel::virtpanel.menu') }}">
                <x-ri-menu-line />
                <span>{{ __('virtpanel::virtpanel.menu') }}</span>
                <span class="vp-menu-current">{{ $currentLabel }}</span>
            </button>

            <div class="vp-crumbs">
                <x-ri-computer-line />
                @if(!$isOwnerViewer)
                    <a href="{{ route('virtpanel.shared') }}" wire:navigate>{{ __('virtpanel::virtpanel.shared_title') }}</a>
                @elseif(\Illuminate\Support\Facades\Route::has('services'))
                    <a href="{{ route('services') }}" wire:navigate>{{ __('virtpanel::virtpanel.breadcrumb_servers') }}</a>
                @else
                    <span>{{ __('virtpanel::virtpanel.breadcrumb_servers') }}</span>
                @endif
                <span aria-hidden="true">/</span>
                <b>{{ $server->hostname }}</b>
            </div>

            {{-- Server header --}}
            <div class="vp-card">
                <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1.25rem;">
                    <div style="display:flex; min-width:0; align-items:center; gap:1.25rem;">
                        <span class="vp-tile vp-tile-lg vp-hdr-icon"><x-ri-server-line /></span>
                        <div style="min-width:0;">
                            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:.75rem;">
                                <h1 style="font-size:1.5rem; font-weight:700; letter-spacing:-.01em; color:var(--vp-text); overflow-wrap:anywhere;">{{ $server->hostname }}</h1>
                                <x-virtpanel::status-badge :status="$server->status" :pulse="in_array($server->status, ['active', 'running', 'installing'])">
                                    {{ ucfirst($server->status) }}
                                </x-virtpanel::status-badge>
                            </div>
                            <div style="display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.75rem;">
                                <span class="vp-chip"><x-ri-cpu-line /> VPS ID <b>{{ $server->vmid }}</b></span>
                                <span class="vp-chip"><x-ri-server-line /> {{ __('virtpanel::virtpanel.node') }} <b>{{ $server->node }}</b></span>
                                <span class="vp-chip"><x-ri-stack-line /> {{ __('virtpanel::virtpanel.cluster') }} <b>{{ $cluster->name }}</b></span>
                            </div>
                        </div>
                    </div>

                    @if($cluster->console_enabled && $cluster->feature('console'))
                        <a href="{{ route('virtpanel.console', $service) }}" class="vp-console-btn">
                            <x-ri-terminal-box-line style="width:1rem;height:1rem;" />
                            {{ __('virtpanel::virtpanel.console') }}
                            <x-ri-external-link-line style="width:.875rem;height:.875rem;opacity:.75;" />
                        </a>
                    @endif
                </div>
            </div>

            @unless($isOwnerViewer)
                <p class="vp-note" style="margin:0;">
                    <x-ri-team-line />
                    <span>{{ __('virtpanel::virtpanel.shared_banner', ['owner' => $service->user?->name ?: $service->user?->email]) }}</span>
                </p>
            @endunless

            @if($server->ddos_state === 'mitigating' || $server->ddos_state === 'review')
                <div class="vp-card" style="border-color:var(--vp-bad);"
                     @if($server->ddos_state === 'mitigating' && $server->ddos_until)
                         x-data="{ end: {{ $server->ddos_until->timestamp }}, left: 0,
                                   tick() { this.left = Math.max(0, this.end - Math.floor(Date.now() / 1000)); },
                                   fmt() { const h = Math.floor(this.left / 3600), m = Math.floor((this.left % 3600) / 60), s = this.left % 60;
                                           return (h > 0 ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0'); } }"
                         x-init="tick(); setInterval(() => tick(), 1000)"
                     @endif>
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:1rem;">
                        <span class="vp-tile" style="background:var(--vp-stop-bg); color:var(--vp-stop-text);"><x-ri-shield-flash-line /></span>
                        <div style="min-width:0; flex:1 1 16rem;">
                            <h2 style="font-size:1.0625rem; font-weight:600; color:var(--vp-text);">
                                @if($server->meta('ddos_direction') === 'out')
                                    {{ $server->ddos_state === 'review' ? __('virtpanel::virtpanel.ddos_out_review_title') : __('virtpanel::virtpanel.ddos_out_title') }}
                                @else
                                    {{ $server->ddos_state === 'review' ? __('virtpanel::virtpanel.ddos_review_title') : __('virtpanel::virtpanel.ddos_title') }}
                                @endif
                            </h2>
                            <p style="margin-top:.2rem; font-size:.875rem; color:var(--vp-muted);">
                                @if($server->meta('ddos_direction') === 'out')
                                    {{ $server->ddos_state === 'review' ? __('virtpanel::virtpanel.ddos_out_review_body') : __('virtpanel::virtpanel.ddos_out_body') }}
                                @else
                                    {{ $server->ddos_state === 'review' ? __('virtpanel::virtpanel.ddos_review_body') : __('virtpanel::virtpanel.ddos_body') }}
                                @endif
                            </p>
                        </div>
                        @if($server->ddos_state === 'mitigating' && $server->ddos_until)
                            <div style="text-align:center;">
                                <small style="display:block; font-size:.75rem; color:var(--vp-muted);">{{ __('virtpanel::virtpanel.ddos_back_in') }}</small>
                                <strong style="font-size:1.5rem; font-variant-numeric:tabular-nums; color:var(--vp-text);" x-text="left > 0 ? fmt() : @js(__('virtpanel::virtpanel.ddos_any_moment'))">—</strong>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            @if($server->status === 'suspended')
                <div class="vp-card" style="text-align:center; padding:2.5rem 1.5rem;">
                    <span class="vp-tile vp-tile-lg" style="background:var(--vp-stop-bg); color:var(--vp-stop-text); margin-bottom:1rem;"><x-ri-forbid-line /></span>
                    <h2 style="font-size:1.125rem; font-weight:600; color:var(--vp-text);">{{ __('virtpanel::virtpanel.suspended_title') }}</h2>
                    <p style="margin:.35rem auto 0; max-width:28rem; color:var(--vp-muted);">{{ __('virtpanel::virtpanel.suspended_body') }}</p>
                </div>
            @elseif($server->status === 'installing' && !$reinstallInProgress)
                <div class="vp-card" style="text-align:center; padding:2.5rem 1.5rem;" wire:poll.5s>
                    <x-ri-loader-5-fill class="mx-auto size-8 animate-spin text-primary" />
                    <h2 style="margin-top:1rem; font-size:1.125rem; font-weight:600; color:var(--vp-text);">{{ __('virtpanel::virtpanel.installing_title') }}</h2>
                    <p style="margin:.35rem auto 0; max-width:28rem; color:var(--vp-muted);">{{ __('virtpanel::virtpanel.installing_body') }}</p>
                </div>
            @else
                {{-- Page content --}}
                <div class="space-y-5">
                    {{ $slot }}
                </div>
            @endif
        </div>
    </div>
</div>
</div>
