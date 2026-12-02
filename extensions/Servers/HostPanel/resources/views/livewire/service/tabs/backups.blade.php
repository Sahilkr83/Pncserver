@php
    $sch = $backupInfo['schedule'] ?? [];
    $failed = collect($backupInfo['log'] ?? [])->first();
@endphp

@if ($browseBackup !== null)
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">Restore files from <span class="font-mono text-sm">{{ $browseBackup }}</span></h2>
            <x-button.secondary class="!w-fit" type="button" wire:click="closeBrowse">Close</x-button.secondary>
        </div>
        <p class="text-sm font-mono">/{{ $browsePath }}</p>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <tbody>
                    @if ($browsePath !== '')
                        <tr class="border-b border-neutral"><td class="py-2" colspan="3"><button type="button" class="text-primary-600 cursor-pointer" wire:click="browseUp">↑ Up one level</button></td></tr>
                    @endif
                    @forelse ($browseEntries as $e)
                        <tr class="border-b border-neutral" wire:key="be-{{ md5($e['name']) }}">
                            <td class="py-2 pr-3 w-8"><input type="checkbox" wire:model="browseSelected" value="{{ $e['name'] }}" /></td>
                            <td class="py-2 pr-3 font-mono break-all">
                                @if ($e['type'] === 'dir')
                                    <button type="button" class="text-primary-600 font-semibold cursor-pointer" wire:click="browseInto({{ \Illuminate\Support\Js::from($e['name']) }})">{{ $e['name'] }}/</button>
                                @else
                                    {{ $e['name'] }}
                                @endif
                            </td>
                            <td class="py-2 text-muted whitespace-nowrap">{{ $e['type'] === 'file' ? $bytes($e['size']) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-4 text-muted">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="restoreOverwrite" /> Overwrite files that already exist (otherwise existing files are kept)</label>
        <div><x-button.primary class="!w-fit" type="button" wire:click="restoreSelected" wire:loading.attr="disabled" wire:target="restoreSelected" wire:confirm="Restore the ticked items?">Restore ticked items</x-button.primary></div>
        <p class="text-xs text-muted">Only items whose names use letters, digits and . _ - @ + = , space can be restored one by one; restore the whole backup for anything else.</p>
    </div>
@endif

@if ($failed && empty($failed['ok']))
    <div class="rounded-lg border border-error bg-error/10 p-3 text-sm text-error">
        The last {{ $failed['trigger'] ?? '' }} backup failed ({{ $when($failed['t'] ?? null) }}){{ !empty($failed['error']) ? ': ' . $failed['error'] : '' }}.
    </div>
@endif

<div class="card p-5 flex flex-wrap items-center justify-between gap-3" style="{{ $cardStyle }}">
    <div>
        <h2 class="font-semibold">Backups</h2>
        <p class="text-sm text-muted">A backup contains your files, databases@if ($backupInfo['mail_enabled'] ?? false) and e-mail @endif. Your plan keeps up to {{ $limits['backups'] }}.@if (!empty($backupInfo['encryption'])) Backups are stored encrypted. @endif</p>
        @if ($backupInfo['mail_enabled'] ?? false)
            <label class="text-sm flex items-center gap-2 mt-2"><input type="checkbox" wire:model="includeMail" /> Include e-mail in manual backups</label>
        @endif
    </div>
    <x-button.primary class="!w-fit" type="button" wire:click="createBackup" wire:loading.attr="disabled" wire:target="createBackup" :disabled="$backupRunning">
        {{ $backupRunning ? 'Backup running…' : 'Create backup' }}
    </x-button.primary>
</div>

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Automatic backups</h2>
    <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
        <div>
            <label class="text-xs text-muted">How often</label>
            <select wire:model="schFreq" class="{{ $input }}"><option value="off">Off</option><option value="daily">Every day</option><option value="weekly">Every week</option></select>
        </div>
        <div>
            <label class="text-xs text-muted">At (server time)</label>
            <select wire:model="schHour" class="{{ $input }}">@for ($h = 0; $h < 24; $h++)<option value="{{ $h }}">{{ sprintf('%02d:00', $h) }}</option>@endfor</select>
        </div>
        <div>
            <label class="text-xs text-muted">On (weekly)</label>
            <select wire:model="schWeekday" class="{{ $input }}">@foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $i => $dn)<option value="{{ $i }}">{{ $dn }}</option>@endforeach</select>
        </div>
        <div>
            <label class="text-xs text-muted">Keep the newest (max {{ $limits['backups'] }})</label>
            <input type="number" min="1" max="{{ max(1, $limits['backups']) }}" wire:model="schKeep" class="{{ $input }}" />
        </div>
        <x-button.secondary class="!w-fit" type="button" wire:click="saveSchedule" wire:loading.attr="disabled" wire:target="saveSchedule">Save schedule</x-button.secondary>
    </div>
    <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="schMail" /> Include e-mail</label>
    <p class="text-xs text-muted">
        @if (($backupInfo['next_run'] ?? null) && ($sch['freq'] ?? 'off') !== 'off') Next automatic backup: {{ $when($backupInfo['next_run']) }}. @endif
        Older automatic backups beyond the number to keep are removed; backups you made yourself are never removed automatically. Automatic backups use space from the same {{ $limits['backups'] }} backup slot(s).
    </p>
</div>

<div class="card overflow-hidden" style="{{ $cardStyle }}">
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr class="text-left text-muted border-b border-neutral">
            <th class="py-2 px-4 font-medium">Backup</th><th class="py-2 px-4 font-medium">Size</th><th class="py-2 px-4 font-medium">Check</th><th class="py-2 px-4 font-medium text-right">Actions</th>
        </tr></thead>
        <tbody>
            @forelse (array_reverse($backups) as $b)
                <tr class="border-b border-neutral" wire:key="b-{{ $b['name'] }}">
                    <td class="py-2 px-4"><span class="font-mono">{{ $b['name'] }}</span><span class="text-muted"> · {{ $when($b['created']) }} · {{ ($b['trigger'] ?? 'manual') === 'schedule' ? 'automatic' : 'manual' }}{{ !empty($b['encrypted']) ? ' · encrypted' : '' }}</span></td>
                    <td class="py-2 px-4 text-muted whitespace-nowrap">{{ $bytes($b['size']) }}</td>
                    <td class="py-2 px-4 whitespace-nowrap">
                        @if (($b['verified_ok'] ?? null) === true) <span class="text-success">✓ verified {{ $when($b['verified_at'] ?? null) }}</span>
                        @elseif (($b['verified_ok'] ?? null) === false) <span class="text-error">✗ damaged</span>
                        @else <span class="text-muted">not verified</span> @endif
                    </td>
                    <td class="py-2 px-4 text-right whitespace-nowrap">
                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="verifyBackup({{ \Illuminate\Support\Js::from($b['name']) }})" wire:loading.attr="disabled" wire:target="verifyBackup">Verify</button>
                        <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="openBackup({{ \Illuminate\Support\Js::from($b['name']) }})" wire:loading.attr="disabled" wire:target="openBackup">Browse / restore files</button>
                        <a class="text-primary-600 mr-3" href="{{ route('hostpanel.backups.download', ['service' => $serviceId, 'name' => $b['name']]) }}">Download</a>
                        <button type="button" class="text-primary-600 cursor-pointer mr-3"
                            wire:click="restoreBackup({{ \Illuminate\Support\Js::from($b['name']) }})"
                            wire:confirm="Restore the whole backup? Files and databases are overwritten with the versions in the backup."
                            wire:loading.attr="disabled" wire:target="restoreBackup">
                            <span wire:loading.remove wire:target="restoreBackup">Restore all</span><span wire:loading wire:target="restoreBackup">Restoring…</span>
                        </button>
                        <button type="button" class="text-error cursor-pointer"
                            wire:click="deleteBackup({{ \Illuminate\Support\Js::from($b['name']) }})"
                            wire:confirm="Delete this backup?">Delete</button>
                        @if (($b['mailboxes'] ?? 0) > 0 && $mailboxes !== [])
                            <div class="mt-1 text-xs text-muted">Restore mail of:
                                @foreach ($mailboxes as $mb)
                                    <button type="button" class="text-primary-600 cursor-pointer ml-1" wire:click="restoreMailbox({{ \Illuminate\Support\Js::from($b['name']) }}, {{ \Illuminate\Support\Js::from($mb) }})" wire:confirm="Put the mail of {{ $mb }} from this backup back? Newer messages are kept.">{{ $mb }}</button>
                                @endforeach
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-muted">No backups yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>

@if (!empty($backupInfo['remote']['enabled']))
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h3 class="font-semibold">Off-server copies</h3>
        <p class="text-xs text-muted">Every new backup is also copied to remote storage; the newest {{ $backupInfo['remote']['keep'] ?? '' }} are kept. To restore one, copy it back to the server first.</p>
        <table class="w-full text-sm">
            <tbody>
                @forelse ($remoteBackups as $rb)
                    <tr class="border-b border-neutral" wire:key="rb-{{ $rb['name'] }}">
                        <td class="py-2 pr-3 font-mono break-all">{{ $rb['name'] }} <span class="font-sans text-muted">· {{ $when($rb['created']) }} · {{ $bytes($rb['size']) }}</span></td>
                        <td class="py-2 text-right whitespace-nowrap">
                            @if (empty($rb['local']))
                                <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="fetchRemote({{ \Illuminate\Support\Js::from($rb['name']) }})" wire:loading.attr="disabled" wire:target="fetchRemote">Copy back to server</button>
                            @else
                                <span class="text-muted mr-3">also on the server</span>
                            @endif
                            <button type="button" class="text-error cursor-pointer" wire:click="deleteRemote({{ \Illuminate\Support\Js::from($rb['name']) }})" wire:confirm="Delete this off-server copy?">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-muted">No off-server copies yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endif

<div class="card p-5" style="{{ $cardStyle }}">
    <h3 class="font-semibold mb-2">Backup history</h3>
    <ul class="text-sm flex flex-col gap-1">
        @forelse ($backupInfo['log'] ?? [] as $l)
            <li>{{ !empty($l['ok']) ? '✅' : '❌' }} <span class="text-muted">{{ $when($l['t'] ?? null) }}</span> · {{ ($l['trigger'] ?? '') === 'schedule' ? 'automatic' : 'manual' }}
                @if (!empty($l['ok'])) · {{ $bytes($l['size'] ?? 0) }}@if (!empty($l['error'])) · <span class="text-warning">{{ $l['error'] }}</span>@endif @else · {{ $l['error'] ?? 'failed' }} @endif</li>
        @empty
            <li class="text-muted">No backup runs yet.</li>
        @endforelse
    </ul>
    <p class="text-xs text-muted mt-3">Tip: press <strong>Verify</strong> on a backup now and then. A backup you have never checked might not restore when you need it.</p>
</div>
