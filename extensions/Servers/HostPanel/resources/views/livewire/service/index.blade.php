@php
    $bytes = function ($n) {
        if (!is_numeric($n)) {
            return '—';
        }
        $n = (float) $n;
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($n >= 1024 && $i < count($u) - 1) {
            $n /= 1024;
            $i++;
        }

        return ($i === 0 ? (int) $n : number_format($n, 1)) . ' ' . $u[$i];
    };
    $tabs = [
        'overview' => 'Overview', 'files' => 'Files', 'databases' => 'Databases', 'domains' => 'Domains', 'dns' => 'DNS',
        'ssl' => 'SSL', 'email' => 'E-mail', 'backups' => 'Backups', 'security' => 'Security', 'sftp' => 'SFTP', 'logs' => 'Logs & stats', 'apps' => 'Apps', 'sites' => 'Sites',
        'php' => 'PHP', 'cron' => 'Cron jobs', 'activity' => 'Activity',
    ];
    $box = 'rounded-lg border border-neutral bg-background p-4';
    $input = 'bg-background border border-neutral rounded-md px-3 py-2 text-sm w-full';
    $cardStyle = 'border: 1px solid rgba(128,128,128,.35); border-radius: .75rem';
    $segments = $path === '' ? [] : explode('/', $path);
    $agentOld = $caps !== [] && (int) ($caps['api'] ?? 1) < 2;
    $when = fn ($t) => $t ? date('Y-m-d H:i', (int) $t) : '—';
@endphp

<div class="flex flex-col gap-6" @if ($tab === 'backups' && $backupRunning) wire:poll.5s="pollBackups" @elseif ($tab === 'security' && !empty($malwareInfo['running'])) wire:poll.5s="pollMalware" @endif>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Hosting Panel</h1>
            <p class="text-sm text-muted">{{ $service->product->name }} · account <span class="font-mono">{{ $account }}</span></p>
        </div>
        <x-button.secondary class="!w-fit" type="button" wire:click="refresh" wire:loading.attr="disabled">
            <x-ri-refresh-line class="size-4" /> Refresh
        </x-button.secondary>
    </div>

    @unless ($isActive)
        <div class="rounded-lg border border-warning bg-warning/10 p-4 text-warning">
            This hosting service is not active, so the panel is read-only. Pay any open invoice to bring it back.
        </div>
    @endunless

    @if ($agentOld)
        <div class="rounded-lg border border-warning bg-warning/10 p-3 text-sm text-warning">
            The hosting server runs an older HostPanel agent, so some newer features (DNS, SSL dashboard, logs, activity and more) are not available yet.
        </div>
    @endif

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')"
                class="px-4 py-2 text-sm font-semibold rounded-full duration-200 cursor-pointer {{ $tab === $key ? 'bg-primary/10 text-primary-600' : 'text-muted' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Feedback --}}
    @if ($flash)
        <div class="rounded-lg border border-success bg-success/10 p-3 text-sm text-success">{{ $flash }}</div>
    @endif
    @if ($error)
        <div class="rounded-lg border border-error bg-error/10 p-3 text-sm text-error">{{ $error }}</div>
    @endif
    @if ($secret)
        <div class="{{ $box }}" x-data="{ copied: false }">
            <p class="text-sm text-muted mb-2">{{ $secretLabel }}</p>
            <div class="flex items-center gap-3">
                <code class="font-mono text-sm break-all select-all">{{ $secret }}</code>
                <button type="button" class="text-muted hover:text-primary cursor-pointer" data-copy="{{ $secret }}"
                    x-on:click="navigator.clipboard.writeText($el.dataset.copy); copied = true; setTimeout(() => copied = false, 1500)">
                    <span x-show="!copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
            <p class="text-xs text-muted mt-2">Save it now — it cannot be shown again (you can set a new one anytime).</p>
        </div>
    @endif

    <div wire:loading.class="opacity-60" wire:target="setTab,refresh,openDir,openChild,goUp" class="flex flex-col gap-6">
        @include('hostpanel::livewire.service.tabs.' . $tab)
    </div>
</div>
