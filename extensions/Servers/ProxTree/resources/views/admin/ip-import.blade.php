<x-filament-panels::page>
    @include('proxtree::admin.partials.styles')
    <div class="pt-wrap">
        <div class="pt-alert">
            This registers addresses in the ProxTree control plane inventory only. It does not configure them on the node's network interface; an address the node does not report stays unsellable.
        </div>

        <x-filament::section heading="1. Source">
            <div class="pt-grid pt-grid-2">
                @if (count($this->servers) > 1)
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="serverId">
                            @foreach ($this->servers as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="nodeId">
                        <option value="">Select node…</option>
                        @foreach ($this->nodes as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="defaultMode">
                        <option value="oversell">Default mode: shared (oversell)</option>
                        <option value="dedicated">Default mode: dedicated</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input type="number" min="1" wire:model="defaultMax" placeholder="Default max instances (shared only)" />
                </x-filament::input.wrapper>
            </div>
            <p class="pt-hint" style="margin-top:1rem">One entry per line: <code>address-or-cidr[,label[,mode[,max_instances]]]</code>. A range as <code>first-last</code> (e.g. <code>203.0.113.10-203.0.113.50</code>) adds every IP in between. CSV or TXT, max 1 MB / {{ \Paymenter\Extensions\Servers\ProxTree\Services\IpImport::MAX_ROWS }} rows.</p>
            <input type="file" wire:model="file" accept=".csv,.txt,text/plain,text/csv" class="pt-file" style="margin-top:.75rem" />
            @error('file') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
            <textarea wire:model="pasted" rows="5" class="pt-textarea" style="margin-top:.75rem" placeholder="…or paste addresses here"></textarea>
            <div class="mt-3">
                <x-filament::button wire:click="preview" wire:loading.attr="disabled" wire:target="preview,file">Preview</x-filament::button>
            </div>
        </x-filament::section>

        @if ($previewed)
            <x-filament::section heading="2. Preview">
                <p class="mb-3 text-sm">
                    @foreach (['ok' => 'ready', 'imported' => 'imported', 'invalid' => 'invalid', 'duplicate' => 'duplicate in file', 'conflict' => 'already registered', 'failed' => 'failed', 'skipped' => 'skipped'] as $key => $label)
                        @if (($this->summary[$key] ?? 0) > 0)
                            <span class="mr-3"><strong>{{ $this->summary[$key] }}</strong> {{ $label }}</span>
                        @endif
                    @endforeach
                </p>
                @if ($notice)<p class="mb-3 text-sm text-warning-700">{{ $notice }}</p>@endif

                <div class="max-h-96 overflow-auto">
                    <table class="pt-table w-full text-sm">
                        <thead><tr class="text-left text-gray-500 border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pr-3">Line</th><th class="pr-3">Address</th><th class="pr-3">Mode</th><th class="pr-3">Status</th><th>Message</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr class="border-b border-gray-100 dark:border-white/5">
                                    <td class="py-1 pr-3" data-label="Line">{{ $row['line'] }}</td>
                                    <td class="pt-primary pr-3 font-mono" data-label="Address">{{ $row['address'] }}</td>
                                    <td class="pr-3" data-label="Mode">{{ $row['mode'] }}</td>
                                    <td class="pr-3" data-label="Status">{{ $row['status'] }}</td>
                                    <td data-label="Message">{{ $row['message'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="pt-actions" style="margin-top:1rem">
                    @if (!$done && ($this->summary['ok'] ?? 0) > 0)
                        <x-filament::button color="success" wire:click="submit" wire:loading.attr="disabled" wire:target="submit"
                            wire:confirm="Register {{ $this->summary['ok'] }} address(es) on the selected node?">Import {{ $this->summary['ok'] }} address(es)</x-filament::button>
                    @endif
                    @if (collect($rows)->contains(fn ($r) => $r['status'] !== 'ok' && $r['status'] !== 'imported'))
                        <x-filament::button color="gray" wire:click="downloadReport">Download failed-entry report (CSV)</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
