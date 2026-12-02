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
@endphp

<div wire:poll.15s="poll"
    x-data="{
        pcOpen: false,
        pcTitle: '',
        pcMessage: '',
        pcLabel: 'Confirm',
        pcInstance: null,
        openReset(instance) {
            this.pcTitle = 'Reset credentials';
            this.pcMessage = 'A new username and password will be generated. The current login stops working immediately. Continue?';
            this.pcLabel = 'Reset';
            this.pcInstance = instance;
            this.pcOpen = true;
        },
        runReset() {
            this.pcOpen = false;
            $wire.resetCredentials(this.pcInstance);
        },
    }">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-semibold">{{ $service->product->name ?? 'Proxy' }}</h1>
            <p class="text-sm text-muted mt-1">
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
            <x-ri-server-line class="size-10 mx-auto text-muted" />
            <h2 class="text-lg font-semibold mt-4">No proxies provisioned yet</h2>
            <p class="text-sm text-muted mt-2">Your proxy instances will appear here once provisioning completes.</p>
        </div>
    @else
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            @foreach ($instances as $instance)
                @php
                    $id = $instance['id'];
                    $status = $liveStatus[$id] ?? ['available' => false];
                    $pending = $pendingRotations[$id] ?? null;
                    $protocols = $instance['protocols'] ?? [];
                @endphp
                <div class="card p-6 flex flex-col gap-5" wire:key="proxtree-instance-{{ $id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xl font-semibold">{{ $instance['ip'] }}:{{ $instance['port'] }}</span>
                                <button type="button" class="text-muted hover:text-primary duration-200 cursor-pointer"
                                    title="Copy address"
                                    x-data="{ copied: false }"
                                    x-on:click="window.proxtreeCopy('{{ $instance['ip'] }}:{{ $instance['port'] }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-ri-file-copy-line class="size-5" x-show="!copied" />
                                    <x-ri-check-line class="size-5 text-success" x-show="copied" x-cloak />
                                </button>
                            </div>
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach ($protocols as $protocol)
                                    <button type="button"
                                        class="px-2 py-0.5 text-xs font-semibold rounded bg-primary/10 text-primary-600 duration-200 cursor-pointer uppercase"
                                        title="Copy {{ $protocol }} URI"
                                        x-data="{ copied: false }"
                                        x-on:click="window.proxtreeCopy('{{ $protocol }}://{{ $instance['username'] ?? '' }}:{{ $instance['password'] ?? '' }}{{ '@' }}{{ $instance['ip'] }}:{{ $instance['port'] }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                        <span x-show="!copied">{{ $protocol }}</span>
                                        <span x-show="copied" x-cloak>copied</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex flex-col items-end gap-1.5">
                            @if ($pending)
                                <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-warning/20 text-warning">
                                    Rotation pending
                                </span>
                            @endif
                            @if ($status['available'] ?? false)
                                <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-success/20 text-success">Live</span>
                            @else
                                <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-background text-muted">Status unavailable</span>
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <span class="text-xs text-muted uppercase tracking-wide">Username</span>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="font-mono text-sm break-all">{{ $instance['username'] ?? '—' }}</span>
                                <button type="button" class="text-muted hover:text-primary duration-200 cursor-pointer shrink-0"
                                    title="Copy username"
                                    x-data="{ copied: false }"
                                    x-on:click="window.proxtreeCopy('{{ $instance['username'] ?? '' }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-ri-file-copy-line class="size-4" x-show="!copied" />
                                    <x-ri-check-line class="size-4 text-success" x-show="copied" x-cloak />
                                </button>
                            </div>
                        </div>
                        <div x-data="{ show: false }">
                            <span class="text-xs text-muted uppercase tracking-wide">Password</span>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="font-mono text-sm break-all" x-show="show" x-cloak>{{ $instance['password'] ?? '—' }}</span>
                                <span class="font-mono text-sm" x-show="!show">••••••••••••</span>
                                <button type="button" class="text-muted hover:text-primary duration-200 cursor-pointer shrink-0"
                                    x-on:click="show = !show" :title="show ? 'Hide password' : 'Show password'">
                                    <x-ri-eye-line class="size-4" x-show="!show" />
                                    <x-ri-eye-off-line class="size-4" x-show="show" x-cloak />
                                </button>
                                <button type="button" class="text-muted hover:text-primary duration-200 cursor-pointer shrink-0"
                                    title="Copy password"
                                    x-data="{ copied: false }"
                                    x-on:click="window.proxtreeCopy('{{ $instance['password'] ?? '' }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-ri-file-copy-line class="size-4" x-show="!copied" />
                                    <x-ri-check-line class="size-4 text-success" x-show="copied" x-cloak />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 border-t border-neutral pt-4">
                        <div>
                            <span class="text-xs text-muted uppercase tracking-wide">Uptime</span>
                            <p class="text-sm font-semibold mt-1">{{ $formatUptime($status['uptime'] ?? null) }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-muted uppercase tracking-wide">Connections</span>
                            <p class="text-sm font-semibold mt-1">{{ $status['conns'] ?? '—' }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-muted uppercase tracking-wide">Bandwidth In</span>
                            <p class="text-sm font-semibold mt-1">{{ $formatBytes($status['bytes_in'] ?? null) }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-muted uppercase tracking-wide">Bandwidth Out</span>
                            <p class="text-sm font-semibold mt-1">{{ $formatBytes($status['bytes_out'] ?? null) }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-neutral pt-4">
                        <span class="text-xs text-muted">
                            Expires {{ isset($instance['expires_at']) ? \Illuminate\Support\Carbon::parse($instance['expires_at'])->toFormattedDateString() : '—' }}
                        </span>
                        <div class="flex flex-wrap gap-2">
                            <x-button.secondary class="!w-fit" type="button"
                                x-on:click="openReset('{{ $id }}')"
                                wire:loading.attr="disabled"
                                wire:target="resetCredentials">
                                <x-ri-refresh-line class="size-4" /> Reset credentials
                            </x-button.secondary>
                            @if (!$pending)
                                <x-button.secondary class="!w-fit" type="button"
                                    wire:click="$set('rotationFormFor', '{{ $id }}')"
                                    wire:loading.attr="disabled">
                                    <x-ri-swap-line class="size-4" /> Request IP rotation
                                </x-button.secondary>
                            @endif
                        </div>
                    </div>

                    @if ($rotationFormFor === $id)
                        <div class="border-t border-neutral pt-4 flex flex-col gap-3">
                            <x-form.input name="rotationReason" label="Reason (optional)"
                                placeholder="e.g. IP is blocked by a target site"
                                wire:model="rotationReason" />
                            <div class="flex gap-2">
                                <x-button.primary class="!w-fit" type="button"
                                    wire:click="requestRotation"
                                    wire:loading.attr="disabled"
                                    wire:target="requestRotation">
                                    Submit rotation request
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
                wire:loading.attr="disabled" wire:target="resetCredentials">
                <span x-text="pcLabel"></span>
            </x-button.primary>
        </div>
    </div>
</div>
</div>


@script
<script>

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
