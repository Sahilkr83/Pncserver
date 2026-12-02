<x-filament-panels::page>
    @include('proxtree::admin.partials.styles')
    <div class="pt-wrap">
        @if (!$this->ready)
            <div class="pt-alert">
                The ProxTree 1.7 database tables are missing. Run <code>php artisan migrate --path=extensions/Servers/ProxTree/database/migrations --force</code>.
            </div>
        @else
            <x-filament::section heading="Audit log">
                <div class="pt-toolbar">
                    <x-filament::input.wrapper class="pt-field"><x-filament::input type="text" wire:model.live.debounce.400ms="search" placeholder="Action or target…" /></x-filament::input.wrapper>
                    <x-filament::input.wrapper class="pt-field" style="flex:0 1 10rem">
                        <x-filament::input.select wire:model.live="outcome">
                            <option value="all">All outcomes</option><option value="success">Success</option><option value="failed">Failed</option><option value="denied">Denied</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <x-filament::input.wrapper class="pt-field" style="flex:0 1 10rem"><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
                    <x-filament::input.wrapper class="pt-field" style="flex:0 1 10rem"><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
                    <x-filament::button color="gray" wire:click="export">Export CSV</x-filament::button>
                </div>
                @php($logs = $this->logs)
                @if ($logs && $logs->count())
                    <div class="overflow-x-auto"><table class="pt-table w-full text-sm">
                        <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10"><th class="py-2 pr-3">Time</th><th class="pr-3">Admin</th><th class="pr-3">Action</th><th class="pr-3">Target</th><th class="pr-3">Outcome</th><th>Details</th></tr></thead>
                        <tbody>
                        @foreach ($logs as $log)
                            <tr class="border-b border-gray-100 dark:border-white/5 align-top">
                                <td class="py-1 pr-3 whitespace-nowrap" data-label="Time">{{ $log->created_at }}</td>
                                <td class="pr-3" data-label="Admin">{{ $log->user_id ? '#' . $log->user_id : 'system' }}</td>
                                <td class="pt-primary pr-3" data-label="Action">{{ $log->action }}</td>
                                <td class="pr-3" data-label="Target">{{ $log->target_type }} {{ $log->target_id }}</td>
                                <td class="pr-3" data-label="Outcome">{{ $log->outcome }}</td>
                                <td class="font-mono text-xs break-all" data-label="Details">{{ $log->metadata }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <div class="mt-3">{{ $logs->links() }}</div>
                @else
                    <p class="text-sm text-gray-500">No audit entries match.</p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Control-plane API errors (grouped)">
                @forelse ($this->errors as $err)
                    <div class="border-b border-gray-100 py-2 text-sm dark:border-white/5">
                        <span class="font-medium">{{ $err->operation }}</span>
                        <span class="text-gray-500">· HTTP {{ $err->http_status ?? 'n/a' }} · {{ $err->occurrences }}× · last {{ $err->last_seen_at }}</span>
                        <div class="font-mono text-xs break-all">{{ $err->message }}</div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No API errors recorded.</p>
                @endforelse
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
