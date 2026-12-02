@php
    $formatBytes = function ($bytes) {
        if (!is_numeric($bytes)) {
            return '—';
        }
        $bytes = (float) $bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return ($i === 0 ? (int) $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
    };
    $formatUptime = function ($seconds) {
        if (!is_numeric($seconds)) {
            return '—';
        }
        $seconds = (int) $seconds;
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        if ($days > 0) {
            return $days . 'd ' . $hours . 'h';
        }
        if ($hours > 0) {
            return $hours . 'h ' . $minutes . 'm';
        }

        return $minutes . 'm ' . ($seconds % 60) . 's';
    };

    $summaryInstances = collect($instances);
    $stoppedCount = $summaryInstances->filter(fn ($i) => in_array(strtolower((string) ($i['status'] ?? '')), ['suspended', 'stopped'], true))->count();
    $runningCount = $summaryInstances->count() - $stoppedCount;
    $totalConns = collect($liveStatus)->filter(fn ($s) => is_numeric($s['conns'] ?? null))->sum(fn ($s) => (int) $s['conns']);
    $hasConns = collect($liveStatus)->contains(fn ($s) => is_numeric($s['conns'] ?? null));
    $soonest = $summaryInstances->pluck('expires_at')->filter()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d))->sort()->first();
@endphp

<div wire:poll.15s.visible="poll"
    x-data="{
        pcOpen: false,
        pcTitle: '',
        pcMessage: '',
        pcLabel: 'Confirm',
        pcInstance: null,
        pcAction: 'reset',
        q: '',
        f: 'all',
        matches(state, addr) {
            const q = this.q.trim().toLowerCase();
            return (this.f === 'all' || this.f === state) && (q === '' || addr.toLowerCase().includes(q));
        },
        openReset(instance) {
            this.pcTitle = 'Reset credentials';
            this.pcMessage = 'A new username and password will be generated. The current login stops working immediately. Continue?';
            this.pcLabel = 'Reset';
            this.pcAction = 'reset';
            this.pcInstance = instance;
            this.pcOpen = true;
        },
        openPower(instance, action) {
            this.pcTitle = action === 'stop' ? 'Stop proxy' : 'Restart proxy';
            this.pcMessage = action === 'stop'
                ? 'The proxy will stop accepting connections until you start it again. Active connections are dropped. Continue?'
                : 'The proxy is stopped and started again. Active connections are dropped for a few seconds. Continue?';
            this.pcLabel = action === 'stop' ? 'Stop' : 'Restart';
            this.pcAction = action;
            this.pcInstance = instance;
            this.pcOpen = true;
        },
        openBulk(action, count) {
            const labels = { start: 'Start', stop: 'Stop', restart: 'Restart', reset: 'Reset credentials for', rotate: 'Request IP rotation for' };
            this.pcTitle = labels[action] + ' ' + count + ' selected prox' + (count === 1 ? 'y' : 'ies');
            this.pcMessage = {
                start: 'Every selected proxy that is stopped will be started.',
                stop: 'The selected proxies stop accepting connections until you start them again. Active connections are dropped.',
                restart: 'The selected proxies are stopped and started again. Active connections are dropped for a few seconds.',
                reset: 'New usernames and passwords are generated for the selected proxies. The current logins stop working immediately and you must download the proxy list again.',
                rotate: 'A new IP is requested for every selected proxy. Depending on your plan it is assigned right away or after an admin approves it. Username and password do not change. Proxies that are already pending or blocked by the rotation limit are skipped.',
            }[action];
            this.pcLabel = action === 'reset' ? 'Reset all' : (action === 'rotate' ? 'Request rotation' : labels[action]);
            this.pcAction = 'bulk:' + action;
            this.pcInstance = null;
            this.pcOpen = true;
        },
        ptxFit() {
            const el = this.$root;
            el.style.paddingTop = '0px';
            const appTop = el.getBoundingClientRect().top + window.scrollY;
            let bottom = 0;
            document.querySelectorAll('header, nav, [aria-label=utility-bar], #announcement-banner').forEach((n) => {
                if (n.closest('aside') || el.contains(n)) { return; }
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
        },
        runReset() {
            this.pcOpen = false;
            if (this.pcAction === 'bulk:reset') {
                $wire.bulkResetCredentials();
            } else if (this.pcAction === 'bulk:rotate') {
                $wire.bulkRequestRotation();
            } else if (this.pcAction.startsWith('bulk:')) {
                $wire.bulkPower(this.pcAction.slice(5));
            } else if (this.pcAction === 'reset') {
                $wire.resetCredentials(this.pcInstance);
            } else {
                $wire.powerAction(this.pcInstance, this.pcAction);
            }
        },
    }"
    x-init="ptxFit(); setTimeout(() => ptxFit(), 250); setTimeout(() => ptxFit(), 1000); window.addEventListener('resize', () => ptxFit()); document.addEventListener('livewire:navigated', () => ptxFit())">

    <style>
        /* Theme bridge: every colour comes from the ACTIVE Paymenter theme's variables
           (light and .dark both), so any theme applies automatically. */
        :root{
            --ptx-surface:hsl(var(--color-background-secondary,220 14% 14%));
            --ptx-page:hsl(var(--color-background,220 14% 10%));
            --ptx-text:hsl(var(--color-base,220 14% 90%));
            --ptx-line:hsl(var(--color-base,0 0% 50%) / .16);
            --ptx-soft:hsl(var(--color-base,0 0% 50%) / .045);
            --ptx-muted:hsl(var(--color-base,0 0% 50%) / .62);
            --ptx-accent:hsl(var(--color-primary,221 83% 53%));
            --ptx-on-accent:#fff;
            --ptx-ok:hsl(var(--color-success,142 71% 45%));
            --ptx-warn:hsl(var(--color-warning,25 95% 53%));
            --ptx-bad:hsl(var(--color-error,0 75% 60%));
            --ptx-idle:hsl(var(--color-inactive,0 0% 63%));
            --ptx-ok-fg:var(--ptx-ok);--ptx-warn-fg:var(--ptx-warn);--ptx-bad-fg:var(--ptx-bad);
            --ptx-on-ok:#fff;
            --ptx-radius:var(--citadel-card-radius,.85rem);
            --ptx-radius-sm:var(--citadel-button-radius,.5rem);
        }
        @supports (color:color-mix(in srgb,red,blue)){:root{
            --ptx-ok-fg:color-mix(in srgb,var(--ptx-ok) 72%,hsl(var(--color-base,0 0% 50%)));
            --ptx-warn-fg:color-mix(in srgb,var(--ptx-warn) 72%,hsl(var(--color-base,0 0% 50%)));
            --ptx-bad-fg:color-mix(in srgb,var(--ptx-bad) 72%,hsl(var(--color-base,0 0% 50%)));
        }}
        @supports (color:lch(from red l c h)){:root{
            --ptx-on-accent:lch(from hsl(var(--color-primary,221 83% 53%)) clamp(0,(49.44 - l) * infinity,100) 0 0);
            --ptx-on-ok:lch(from hsl(var(--color-success,142 71% 45%)) clamp(0,(49.44 - l) * infinity,100) 0 0);
        }}
        [x-cloak]{display:none!important}
        .ptx-list{display:grid;grid-template-columns:1fr;gap:.75rem}
        @media (min-width:1280px){.ptx-list{grid-template-columns:1fr 1fr}}
        .ptx-card{border:1px solid var(--ptx-line);border-radius:var(--ptx-radius);padding:.9rem 1rem;display:flex;flex-direction:column;gap:.7rem;background:var(--ptx-surface);min-width:0}
        .ptx-top{display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap}
        .ptx-id{display:flex;align-items:center;gap:.5rem;min-width:0}
        .ptx-top-right{display:flex;align-items:center;gap:.4rem}
        .ptx-address{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:1rem;font-weight:600;overflow-wrap:anywhere}
        .ptx-dot{flex:none;width:9px;height:9px;border-radius:9999px;background:var(--ptx-idle)}
        .ptx-dot.is-ok{background:var(--ptx-ok);box-shadow:0 0 0 4px hsl(var(--color-success,142 71% 45%) / .2)}
        .ptx-dot.is-warn{background:var(--ptx-warn);box-shadow:0 0 0 4px hsl(var(--color-warning,25 95% 53%) / .2)}
        .ptx-badge{font-size:.7rem;font-weight:600;padding:.12rem .55rem;border-radius:9999px;border:1px solid currentColor;white-space:nowrap}
        .ptx-badge-ok{color:var(--ptx-ok-fg)}.ptx-badge-warn{color:var(--ptx-warn-fg)}.ptx-badge-off{color:var(--ptx-muted)}
        .ptx-iconbtn{display:inline-flex;align-items:center;justify-content:center;width:1.7rem;height:1.7rem;border-radius:.45rem;color:var(--ptx-muted);cursor:pointer;background:transparent;border:0;transition:background .15s,color .15s}
        .ptx-iconbtn:hover{background:var(--ptx-line);color:inherit}
        .ptx-chips{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem}
        .ptx-chip{font-size:.7rem;font-weight:600;letter-spacing:.03em;padding:.15rem .6rem;border-radius:.4rem;border:1px solid var(--ptx-line);cursor:pointer;background:transparent;color:inherit;transition:background .15s}
        .ptx-chip:hover{background:var(--ptx-line)}
        .ptx-hint{color:var(--ptx-muted);font-size:.72rem}
        .ptx-notice{border:1px solid hsl(var(--color-warning,25 95% 53%) / .4);background:hsl(var(--color-warning,25 95% 53%) / .1);border-radius:var(--ptx-radius-sm);padding:.45rem .7rem;font-size:.8rem}
        .ptx-creds{display:grid;grid-template-columns:1fr 1fr;gap:.6rem}
        @media (max-width:640px){.ptx-creds{grid-template-columns:1fr}}
        .ptx-label{display:block;color:var(--ptx-muted);font-size:.68rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;margin-bottom:.15rem}
        .ptx-field{display:flex;align-items:center;gap:.25rem;border:1px solid var(--ptx-line);border-radius:var(--ptx-radius-sm);padding:.2rem .3rem .2rem .6rem;min-width:0;background:var(--ptx-page)}
        .ptx-value{flex:1;min-width:0;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.85rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .ptx-meta{display:flex;flex-wrap:wrap;gap:.25rem 1rem;font-size:.78rem;color:var(--ptx-muted)}
        .ptx-meta b{font-weight:600;color:inherit;margin-right:.25rem}
        .ptx-meta .is-bad{color:var(--ptx-bad-fg)}
        .ptx-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;border-top:1px solid var(--ptx-line);padding-top:.7rem}
        .ptx-spacer{flex:1}
        .ptx-btn{display:inline-flex;align-items:center;gap:.35rem;border:1px solid var(--ptx-line);background:transparent;color:inherit;border-radius:var(--ptx-radius-sm);padding:.32rem .75rem;font-size:.8rem;font-weight:600;cursor:pointer;transition:background .15s,transform .1s}
        .ptx-btn:hover{background:var(--ptx-line)}
        .ptx-btn:active{transform:scale(.97)}
        .ptx-btn:disabled{opacity:.55;cursor:not-allowed}
        .ptx-btn-sm{padding:.22rem .6rem;font-size:.75rem}
        .ptx-btn-go{background:var(--ptx-ok);border-color:var(--ptx-ok);color:var(--ptx-on-ok)}.ptx-btn-go:hover{background:var(--ptx-ok);filter:brightness(.92)}
        .ptx-btn-primary{background:var(--ptx-accent);border-color:var(--ptx-accent);color:var(--ptx-on-accent)}.ptx-btn-primary:hover{background:var(--ptx-accent);filter:brightness(.92)}
        .ptx-menu{position:relative}
        .ptx-menu-list{position:absolute;right:0;top:100%;margin-top:.3rem;z-index:30;min-width:13rem;background:var(--ptx-surface);color:var(--ptx-text);border:1px solid var(--ptx-line);border-radius:var(--ptx-radius-sm);padding:.25rem;box-shadow:0 10px 30px -12px rgba(0,0,0,.45)}
        .ptx-menu-item{display:flex;align-items:center;gap:.5rem;width:100%;text-align:left;padding:.45rem .6rem;border-radius:.4rem;font-size:.82rem;cursor:pointer;background:transparent;border:0;color:inherit}
        .ptx-menu-item:hover{background:var(--ptx-line)}
        .ptx-test{font-size:.75rem;line-height:1.3;flex-basis:100%}
        .ptx-test-ok{color:var(--ptx-ok-fg)}.ptx-test-bad{color:var(--ptx-bad-fg)}
        .ptx-check{width:15px;height:15px;accent-color:var(--ptx-accent);flex:none}
        .ptx-rotform{border-top:1px solid var(--ptx-line);padding-top:.7rem;display:flex;flex-direction:column;gap:.5rem}
        .ptx-sums{display:grid;grid-template-columns:repeat(2,1fr);gap:.5rem;margin-bottom:.9rem}
        @media (min-width:768px){.ptx-sums{grid-template-columns:repeat(4,1fr)}}
        .ptx-sum{border:1px solid var(--ptx-line);border-radius:var(--ptx-radius);padding:.55rem .8rem;background:var(--ptx-surface);display:flex;flex-direction:column}
        .ptx-sum-label{color:var(--ptx-muted);font-size:.68rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase}
        .ptx-sum-value{font-size:1.15rem;font-weight:700;line-height:1.3}
        .ptx-sum-sub{color:var(--ptx-muted);font-size:.72rem}
        @media (prefers-reduced-motion:reduce){.ptx-btn,.ptx-chip,.ptx-iconbtn{transition:none}}
    </style>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div>
            <h1 class="text-lg font-semibold">{{ $service->product->name ?? 'Proxy' }}</h1>
            <p class="text-xs text-muted">
                @if ($service->expires_at)
                    {{ __('services.renews_on') }}: {{ $service->expires_at->toFormattedDateString() }}
                @endif
            </p>
        </div>
        <span
            class="px-3 py-1 text-xs font-semibold rounded-full
                @if ($service->status === 'active') bg-success/20 text-success
                @elseif($service->status === 'suspended') bg-warning/20 text-warning
                @else bg-error/20 text-error @endif">
            {{ ucfirst($service->status) }}
        </span>
    </div>

    @if ($flash)
        <div class="mb-4 rounded-md border border-success/40 bg-success/10 px-4 py-3 text-sm text-success">
            {{ $flash }}
        </div>
    @endif

    @if (count($instances) === 0)
        <div class="card p-8 text-center">
            <x-ri-server-line class="size-8 mx-auto text-muted" />
            <h2 class="text-lg font-semibold mt-4">No proxies provisioned yet</h2>
            <p class="text-sm text-muted mt-2">Your proxy instances will appear here once provisioning completes.</p>
        </div>
    @else
        {{-- Summary --}}
        <div class="ptx-sums">
            <div class="ptx-sum"><span class="ptx-sum-label">Proxies</span><span class="ptx-sum-value">{{ $summaryInstances->count() }}</span><span class="ptx-sum-sub">in this service</span></div>
            <div class="ptx-sum"><span class="ptx-sum-label">Running</span><span class="ptx-sum-value" style="color:var(--ptx-ok-fg)">{{ $runningCount }}</span><span class="ptx-sum-sub">{{ $stoppedCount }} stopped</span></div>
            <div class="ptx-sum"><span class="ptx-sum-label">Connections</span><span class="ptx-sum-value">{{ $hasConns ? $totalConns : '—' }}</span><span class="ptx-sum-sub">open right now</span></div>
            <div class="ptx-sum"><span class="ptx-sum-label">Expires</span><span class="ptx-sum-value">{{ $soonest ? $soonest->toFormattedDateString() : '—' }}</span><span class="ptx-sum-sub">{{ $soonest ? $soonest->diffForHumans() : 'no expiry' }}</span></div>
        </div>

        {{-- Toolbar: filter, search, export --}}
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['all' => 'All', 'running' => 'Running', 'stopped' => 'Stopped'] as $key => $label)
                    <button type="button" wire:click="setFilter('{{ $key }}')"
                        class="px-2.5 py-1 text-xs font-semibold rounded-full duration-200 cursor-pointer {{ $stateFilter === $key ? 'bg-primary/10 text-primary-600' : 'text-muted' }}">
                        {{ $label }}
                    </button>
                @endforeach
                @if ($summaryInstances->count() > 3)
                    <input type="text" wire:model.live.debounce.400ms="search" placeholder="Search IP…"
                        class="bg-background border border-neutral rounded-md px-2.5 py-1 text-xs"
                        style="min-width: 10rem" />
                @endif
            </div>

            <div style="position: relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                <x-button.secondary class="!w-fit" type="button" x-on:click="open = !open"
                    wire:loading.attr="disabled" wire:target="export">
                    <x-ri-download-2-line class="size-4" /> Export <x-ri-arrow-down-s-line class="size-4" />
                </x-button.secondary>
                <div x-cloak x-show="open"
                    class="rounded-lg border border-neutral bg-background-secondary shadow-lg p-1"
                    style="position: absolute; right: 0; top: 100%; margin-top: .5rem; z-index: 20; width: 17rem">
                    <button type="button" class="block w-full text-left px-3 py-2 text-sm rounded-md hover:text-primary duration-200 cursor-pointer"
                        wire:click="export('txt')" x-on:click="open = false">
                        ip:port:user:pass <span class="text-muted">(.txt)</span>
                    </button>
                    <button type="button" class="block w-full text-left px-3 py-2 text-sm rounded-md hover:text-primary duration-200 cursor-pointer"
                        wire:click="export('uri')" x-on:click="open = false">
                        URI list <span class="text-muted">(.txt)</span>
                    </button>
                    <button type="button" class="block w-full text-left px-3 py-2 text-sm rounded-md hover:text-primary duration-200 cursor-pointer"
                        wire:click="export('csv')" x-on:click="open = false">
                        CSV <span class="text-muted">(spreadsheet)</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Bulk selection bar --}}
        @if ($service->status === 'active' && $summaryInstances->count() > 1)
            <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
                <button type="button" class="px-3 py-1.5 font-semibold rounded-full cursor-pointer text-muted" wire:click="selectAllFiltered">Select all ({{ min($view['total'], 50) }})</button>
                @if (count($selected) > 0)
                    <span class="font-semibold">{{ count($selected) }} selected</span>
                    <button type="button" class="ptx-btn ptx-btn-sm ptx-btn-go" x-on:click="openBulk('start', {{ count($selected) }})" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Start</button>
                    <button type="button" class="ptx-btn ptx-btn-sm" x-on:click="openBulk('restart', {{ count($selected) }})" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Restart</button>
                    <button type="button" class="ptx-btn ptx-btn-sm" x-on:click="openBulk('stop', {{ count($selected) }})" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Stop</button>
                    <button type="button" class="ptx-btn ptx-btn-sm" x-on:click="openBulk('reset', {{ count($selected) }})" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Reset credentials</button>
                    @if ($rotationPolicy !== 'disabled')
                        <input type="text" wire:model="rotationReason" maxlength="500" placeholder="Rotation reason (optional)"
                            style="min-width:11rem;padding:.3rem .6rem;border-radius:.5rem;border:1px solid var(--ptx-line);background:var(--ptx-page);color:var(--ptx-text)" />
                        <button type="button" class="ptx-btn ptx-btn-sm" x-on:click="openBulk('rotate', {{ count($selected) }})" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">{{ $rotationPolicy === 'auto' ? 'Rotate IPs' : 'Request IP rotation' }}</button>
                    @endif
                    <button type="button" class="px-3 py-1.5 font-semibold rounded-full cursor-pointer text-muted" wire:click="clearSelection">Clear</button>
                @endif
                <span class="text-muted" wire:loading wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Working… this can take up to a minute.</span>
            </div>
        @endif

        @if (count($bulkResults) > 0)
            <div class="mb-4 rounded-md border border-neutral px-4 py-3 text-sm">
                <p class="font-semibold mb-2">Bulk result</p>
                @foreach ($bulkResults as $result)
                    <div class="flex flex-wrap gap-3 py-1 border-b border-neutral">
                        <span class="font-mono">{{ $result['address'] }}</span>
                        <span class="font-semibold {{ $result['status'] === 'ok' ? 'text-success' : ($result['status'] === 'failed' ? 'text-error' : 'text-warning') }}">{{ $result['status'] === 'ok' ? 'confirmed' : $result['status'] }}</span>
                        <span class="text-muted">{{ $result['message'] }}</span>
                    </div>
                @endforeach
                @if (collect($bulkResults)->contains(fn ($r) => in_array($r['status'], ['failed', 'unconfirmed'], true)))
                    <button type="button" class="ptx-btn ptx-btn-sm mt-3" wire:click="retryBulk" wire:loading.attr="disabled" wire:target="bulkPower,bulkResetCredentials,bulkRequestRotation,retryBulk">Retry failed ones</button>
                @endif
            </div>
        @endif

        <div class="ptx-list">
            @foreach ($view['rows'] as $instance)
                @php
                    $id = $instance['id'];
                    $status = $liveStatus[$id] ?? ['available' => false];
                    $pending = $pendingRotations[$id] ?? null;
                    $protocols = $instance['protocols'] ?? [];
                    $address = $instance['ip'] . ':' . $instance['port'];
                    $uriHost = str_contains((string) $instance['ip'], ':') ? '[' . $instance['ip'] . ']' : $instance['ip'];
                    $uriFor = fn ($protocol) => $protocol . '://' . rawurlencode((string) ($instance['username'] ?? '')) . ':' . rawurlencode((string) ($instance['password'] ?? '')) . '@' . $uriHost . ':' . $instance['port'];
                    $instanceState = strtolower((string) ($instance['status'] ?? ''));
                    $isStopped = in_array($instanceState, ['suspended', 'stopped'], true);
                    $canPower = $service->status === 'active' && !in_array($instanceState, ['expired', 'deleted', 'terminated', 'failed'], true);
                    $adminLocked = in_array($id, $adminSuspended ?? [], true);
                    if ($adminLocked) {
                        $canPower = false;
                    }
                    $isLive = !$isStopped && ($status['available'] ?? false);
                    $dot = $isStopped ? 'var(--ptx-warn)' : ($isLive ? 'var(--ptx-ok)' : 'var(--ptx-idle)');
                    $expiry = isset($instance['expires_at']) ? \Illuminate\Support\Carbon::parse($instance['expires_at']) : null;
                    $expiresSoon = $expiry && $expiry->isFuture() && $expiry->diffInDays(now()) < 7;
                @endphp
                <div class="ptx-card" wire:key="proxtree-instance-{{ $id }}">

                    <div class="ptx-top">
                        <div class="ptx-id">
                            @if ($service->status === 'active')
                                <input type="checkbox" class="ptx-check" value="{{ $id }}" wire:model.live="selected" aria-label="Select proxy {{ $address }}" />
                            @endif
                            <span class="ptx-dot {{ $isStopped ? 'is-warn' : ($isLive ? 'is-ok' : 'is-off') }}"></span>
                            <span class="ptx-address">{{ $address }}</span>
                            <button type="button" class="ptx-iconbtn" title="Copy address" x-data="{ copied: false }" data-copy="{{ $address }}" x-on:click="window.proxtreeCopy($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                                <x-ri-file-copy-line class="size-4" x-show="!copied" />
                                <x-ri-check-line class="size-4" style="color:var(--ptx-ok-fg)" x-show="copied" x-cloak />
                            </button>
                        </div>
                        <div class="ptx-top-right">
                            @if ($isStopped)
                                <span class="ptx-badge ptx-badge-warn">Stopped</span>
                            @elseif ($isLive)
                                <span class="ptx-badge ptx-badge-ok">Running</span>
                            @else
                                <span class="ptx-badge ptx-badge-off">Status unavailable</span>
                            @endif
                            @if ($pending)
                                <span class="ptx-badge ptx-badge-warn">Rotation pending</span>
                            @endif
                            <div class="ptx-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                                <button type="button" class="ptx-iconbtn" title="More actions" x-on:click="open = !open"><x-ri-more-2-fill class="size-4" /></button>
                                <div class="ptx-menu-list" x-cloak x-show="open">
                                    <button type="button" class="ptx-menu-item" x-on:click="open = false; openReset({{ \Illuminate\Support\Js::from($id) }})" wire:loading.attr="disabled" wire:target="resetCredentials">
                                        <x-ri-refresh-line class="size-4" /> Reset credentials
                                    </button>
                                    @if (!$pending && $rotationPolicy !== 'disabled')
                                        @if (!empty($rotationBlocked[$id]))
                                            <span class="ptx-hint" style="display:block;padding:.4rem .6rem">{{ $rotationBlocked[$id] }}</span>
                                        @else
                                            <button type="button" class="ptx-menu-item" x-on:click="open = false" wire:click="$set('rotationFormFor', {{ \Illuminate\Support\Js::from($id) }})">
                                                <x-ri-swap-line class="size-4" /> {{ $rotationPolicy === 'auto' ? 'Rotate IP' : 'Request IP rotation' }}
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ptx-chips">
                        @foreach ($protocols as $i => $protocol)
                            <button type="button" class="ptx-chip" title="Copy {{ $protocol }} URI" x-data="{ copied: false }" data-copy="{{ $uriFor($protocol) }}" x-on:click="window.proxtreeCopy($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                                <span x-show="!copied">{{ strtoupper($protocol) }}</span>
                                <span x-show="copied" x-cloak>COPIED</span>
                            </button>
                        @endforeach
                        <span class="ptx-hint">Click a protocol to copy its URI</span>
                    </div>

                    @if ($isStopped)
                        <div class="ptx-notice">
                            @if ($adminLocked)
                                This proxy has been suspended by the administrator and refuses connections. Please contact support.
                            @else
                                This proxy is stopped and refuses connections.
                                @if ($canPower) Press <strong>Start</strong> to bring it back. @endif
                            @endif
                        </div>
                    @endif

                    <div class="ptx-creds">
                        <div>
                            <span class="ptx-label">Username</span>
                            <div class="ptx-field">
                                <span class="ptx-value">{{ $instance['username'] ?? '—' }}</span>
                                <button type="button" class="ptx-iconbtn" title="Copy username" x-data="{ copied: false }" data-copy="{{ $instance['username'] ?? '' }}" x-on:click="window.proxtreeCopy($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-ri-file-copy-line class="size-4" x-show="!copied" />
                                    <x-ri-check-line class="size-4" style="color:var(--ptx-ok-fg)" x-show="copied" x-cloak />
                                </button>
                            </div>
                        </div>
                        <div x-data="{ show: false }">
                            <span class="ptx-label">Password</span>
                            <div class="ptx-field">
                                <span class="ptx-value" x-show="show" x-cloak>{{ $instance['password'] ?? '—' }}</span>
                                <span class="ptx-value" x-show="!show">••••••••••••</span>
                                <button type="button" class="ptx-iconbtn" x-on:click="show = !show" :title="show ? 'Hide password' : 'Show password'">
                                    <x-ri-eye-line class="size-4" x-show="!show" />
                                    <x-ri-eye-off-line class="size-4" x-show="show" x-cloak />
                                </button>
                                <button type="button" class="ptx-iconbtn" title="Copy password" x-data="{ copied: false }" data-copy="{{ $instance['password'] ?? '' }}" x-on:click="window.proxtreeCopy($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-ri-file-copy-line class="size-4" x-show="!copied" />
                                    <x-ri-check-line class="size-4" style="color:var(--ptx-ok-fg)" x-show="copied" x-cloak />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="ptx-meta">
                        <span><b>Uptime</b>{{ $isStopped ? '—' : $formatUptime($status['uptime'] ?? null) }}</span>
                        <span><b>Connections</b>{{ $isStopped ? '—' : ($status['conns'] ?? '—') }}</span>
                        <span><b>↓ In</b>{{ $formatBytes($status['bytes_in'] ?? null) }}</span>
                        <span><b>↑ Out</b>{{ $formatBytes($status['bytes_out'] ?? null) }}</span>
                        <span class="{{ $expiry && $expiry->isPast() ? 'is-bad' : '' }}"><b>{{ $expiry && $expiry->isPast() ? 'Expired' : 'Expires' }}</b>{{ $expiry ? $expiry->toFormattedDateString() . ' (' . $expiry->diffForHumans() . ')' : 'no expiry' }}</span>
                    </div>

                    <div class="ptx-actions">
                        @if ($canPower)
                            @if ($isStopped)
                                <button type="button" class="ptx-btn ptx-btn-go" wire:click="powerAction({{ \Illuminate\Support\Js::from($id) }}, 'start')" wire:loading.attr="disabled" wire:target="powerAction">
                                    <x-ri-play-line class="size-4" />
                                    <span wire:loading.remove wire:target="powerAction">Start</span>
                                    <span wire:loading wire:target="powerAction">Working…</span>
                                </button>
                            @else
                                <button type="button" class="ptx-btn" x-on:click="openPower({{ \Illuminate\Support\Js::from($id) }}, 'restart')" wire:loading.attr="disabled" wire:target="powerAction">
                                    <x-ri-restart-line class="size-4" /> Restart
                                </button>
                                <button type="button" class="ptx-btn" x-on:click="openPower({{ \Illuminate\Support\Js::from($id) }}, 'stop')" wire:loading.attr="disabled" wire:target="powerAction">
                                    <x-ri-stop-line class="size-4" /> Stop
                                </button>
                            @endif
                        @endif
                        <button type="button" class="ptx-btn" wire:click="testProxy({{ \Illuminate\Support\Js::from($id) }})" wire:loading.attr="disabled" wire:target="testProxy">
                            <x-ri-pulse-line class="size-4" />
                            <span wire:loading.remove wire:target="testProxy">Test</span>
                            <span wire:loading wire:target="testProxy">Testing…</span>
                        </button>
                        <span class="ptx-spacer"></span>
                        <button type="button" class="ptx-btn" title="Copy ip:port:user:pass" x-data="{ copied: false }" data-copy="{{ $address }}:{{ $instance['username'] ?? '' }}:{{ $instance['password'] ?? '' }}" x-on:click="window.proxtreeCopy($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                            <x-ri-file-copy-line class="size-4" x-show="!copied" />
                            <x-ri-check-line class="size-4" style="color:var(--ptx-ok-fg)" x-show="copied" x-cloak />
                            <span x-show="!copied">Copy all</span><span x-show="copied" x-cloak>Copied</span>
                        </button>
                        @if (!empty($testResults[$id]))
                            <span class="ptx-test {{ $testResults[$id]['ok'] ? 'ptx-test-ok' : 'ptx-test-bad' }}" title="Tested at {{ $testResults[$id]['at'] }}">● {{ $testResults[$id]['message'] }}</span>
                        @endif
                    </div>

                    @if ($rotationFormFor === $id)
                        <div class="ptx-rotform">
                            <x-form.input name="rotationReason" label="Reason (optional)"
                                placeholder="e.g. IP is blocked by a target site"
                                wire:model="rotationReason" />
                            <div class="flex gap-2">
                                <x-button.primary class="!w-fit" type="button"
                                    wire:click="requestRotation"
                                    wire:loading.attr="disabled"
                                    wire:target="requestRotation">
                                    {{ $rotationPolicy === 'auto' ? 'Rotate now' : 'Submit rotation request' }}
                                </x-button.primary>
                                <x-button.secondary class="!w-fit" type="button"
                                    wire:click="$set('rotationFormFor', null)">
                                    Cancel
                                </x-button.secondary>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($view['total'] === 0)
            <p class="text-sm text-muted py-6 text-center">No proxies match your search.</p>
        @endif

        @if ($view['pages'] > 1)
            <div class="mt-6 flex flex-wrap items-center justify-center gap-2 text-sm">
                <button type="button" class="px-3 py-1.5 rounded-md border border-neutral cursor-pointer" wire:click="gotoPage({{ $view['page'] - 1 }})" @disabled($view['page'] <= 1)>Previous</button>
                <span class="text-muted">Page {{ $view['page'] }} of {{ $view['pages'] }} · {{ $view['total'] }} proxies</span>
                <button type="button" class="px-3 py-1.5 rounded-md border border-neutral cursor-pointer" wire:click="gotoPage({{ $view['page'] + 1 }})" @disabled($view['page'] >= $view['pages'])>Next</button>
            </div>
        @endif
    @endif

{{-- Self-contained confirmation dialog. The Alpine `confirmation` store is a
     feature of some themes only: themes such as citadel define the store but
     never render the modal markup, so using it left the customer with no
     visible dialog and no way to confirm. This dialog ships with the component
     and therefore works on every theme. --}}
<div x-cloak x-show="pcOpen" x-on:keydown.escape.window="pcOpen = false"
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    style="background: rgba(0,0,0,.5)">
    <div x-on:click.outside="pcOpen = false"
        class="w-full max-w-md rounded-lg border border-neutral bg-background-secondary p-6 text-left shadow-lg">
        <h2 class="text-lg font-semibold" x-text="pcTitle"></h2>
        <p class="mt-3 text-sm text-muted" x-text="pcMessage"></p>
        <div class="mt-6 flex justify-end gap-2">
            <x-button.secondary class="!w-fit" type="button" x-on:click="pcOpen = false">Cancel</x-button.secondary>
            <x-button.primary class="!w-fit" type="button" x-on:click="runReset()"
                wire:loading.attr="disabled" wire:target="resetCredentials,powerAction">
                <span x-text="pcLabel"></span>
            </x-button.primary>
        </div>
    </div>
</div>
</div>


@script
<script>

    // Colours follow the active theme through CSS variables (see the style block); no JS needed.

    window.proxtreeCopy = function (text) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text);
            return;
        }
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        document.execCommand('copy');
        document.body.removeChild(area);
    };
</script>
@endscript
