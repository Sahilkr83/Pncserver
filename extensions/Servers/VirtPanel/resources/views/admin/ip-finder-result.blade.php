@php
    $f = $getLivewire()->finder ?? [];
    $items = $f['items'] ?? [];
    $mono = 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;';
@endphp

@if (count($items) > 0)
    <div
        x-data="{
            copied: false,
            copy() {
                const text = @js(collect($items)->pluck('address')->implode("\n"));
                const done = () => { this.copied = true; setTimeout(() => this.copied = false, 1500) };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done).catch(() => this.fallback(text, done));
                } else { this.fallback(text, done); }
            },
            fallback(text, done) {
                const el = document.createElement('textarea');
                el.value = text; el.setAttribute('readonly', ''); el.style.position = 'fixed'; el.style.opacity = '0';
                document.body.appendChild(el); el.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                document.body.removeChild(el);
            },
        }"
        style="padding:.875rem 1rem;border-radius:1rem;border:1px solid rgba(34,197,94,.35);background:rgba(34,197,94,.06);"
    >
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem .75rem;">
            <div style="min-width:0;">
                <div class="text-gray-950 dark:text-white" style="font-weight:600;font-size:.9375rem;">
                    {{ count($items) }} free {{ $f['family'] }} {{ \Illuminate\Support\Str::plural('IP', count($items)) }} — next in line
                </div>
                <div class="text-xs text-gray-500 dark:text-gray-400">
                    Order: {{ $f['order'] }} · {{ $f['available'] }} free to give out
                    @if (($f['skipped'] ?? 0) > 0) · {{ $f['skipped'] }} left out (problem or held back)@endif
                    @if (count($items) < ($f['requested'] ?? 0)) · only {{ count($items) }} of {{ $f['requested'] }} available @endif
                </div>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <x-filament::button size="sm" color="gray" outlined x-on:click="copy()">
                    <span x-show="!copied">Copy all</span><span x-show="copied" x-cloak>Copied</span>
                </x-filament::button>
                <x-filament::button size="sm" color="warning" outlined wire:click="reserveFound" wire:confirm="Reserve these IPs? They will not be given to any VPS automatically.">Reserve these</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="clearFinder">Close</x-filament::button>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(14rem,1fr));gap:.5rem;margin-top:.75rem;">
            @foreach ($items as $item)
                <div style="padding:.5rem .625rem;border-radius:.625rem;background:rgba(148,163,184,.12);min-width:0;">
                    <div class="text-gray-950 dark:text-white" style="{{ $mono }}font-weight:600;overflow-wrap:anywhere;">{{ $item['address'] }}</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400" style="overflow-wrap:anywhere;">
                        {{ $item['pool'] }}@if ($item['series']) · {{ $item['series'] }}@endif
                        @if ($item['gateway']) · gw {{ $item['gateway'] }}@endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
