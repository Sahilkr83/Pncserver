<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="font-semibold">Account activity</h2>
            <p class="text-xs text-muted">Changes made to your hosting account: files, databases, domains, DNS, mail, SSL, backups and settings.</p>
        </div>
        <div class="flex items-end gap-2">
            <div>
                <label class="text-xs text-muted">Show</label>
                <select wire:model="historyKind" wire:change="filterHistory" class="{{ $input }}">
                    <option value="">Everything</option>
                    @foreach (['file' => 'Files', 'db' => 'Databases', 'domain' => 'Domains', 'dns' => 'DNS', 'mail' => 'E-mail', 'ssl' => 'SSL', 'backup' => 'Backups', 'security' => 'Security', 'php' => 'PHP', 'cron' => 'Cron', 'dev' => 'Environment', 'account' => 'Account'] as $k => $label)
                        <option value="{{ $k }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <tbody>
                @forelse ($historyItems as $h)
                    <tr class="border-b border-neutral" wire:key="h-{{ $loop->index }}">
                        <td class="py-1.5 pr-3 text-muted whitespace-nowrap">{{ $when($h['time']) }}</td>
                        <td class="py-1.5 pr-3 font-mono whitespace-nowrap">{{ $h['action'] }}</td>
                        <td class="py-1.5 break-all">{{ $h['detail'] }}</td>
                    </tr>
                @empty
                    <tr><td class="py-4 text-muted">No activity recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
