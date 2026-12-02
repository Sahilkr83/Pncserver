@php($users = $sftpInfo['users'] ?? [])
@if (!($sftpInfo['ready'] ?? false))
    <div class="{{ $box }} text-sm text-muted">SFTP is not set up on this server yet. Please ask your provider.</div>
@elseif (($sftpInfo['limit'] ?? 0) < 1)
    <div class="{{ $box }} text-sm text-muted">SFTP access is not included in your plan.</div>
@else
    @if (!empty($sftpInfo['over_disk']))
        <div class="rounded-lg border border-warning bg-warning/10 p-3 text-sm text-warning">Your disk space is over the plan limit, so SFTP is read-only until you free space (delete files with the Files tab or upgrade).</div>
    @endif

    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-2">How to connect</h2>
        <p>Server <span class="font-mono">{{ $sftpHost }}</span> · port <span class="font-mono">{{ $sftpPort }}</span> · protocol <strong>SFTP</strong> (SSH File Transfer Protocol — not plain FTP).</p>
        <p class="font-mono text-xs mt-2 break-all">sftp -P {{ $sftpPort }} {{ $users[0]['name'] ?? $account . '_name' }}@{{ $sftpHost }}</p>
        <p class="text-xs text-muted mt-2">Works with FileZilla, WinSCP, Cyberduck and similar programs. Each SFTP user sees only the folder you give it (as <span class="font-mono">/files</span>) and has no shell access. Files uploaded by SFTP use your plan's disk space.</p>
    </div>

    <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Create an SFTP user <span class="text-sm text-muted font-normal">({{ count($users) }} of {{ $sftpInfo['limit'] }})</span></h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div><label class="text-xs text-muted">Name (a-z, 0-9) — becomes <span class="font-mono">{{ $account }}_name</span></label><input type="text" wire:model="sfLabel" placeholder="developer" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Folder (empty = your whole home)</label><input type="text" wire:model="sfPath" placeholder="public_html/example.com" class="{{ $input }} font-mono" /></div>
            @if ($sftpInfo['password_auth'] ?? true)
                <div><label class="text-xs text-muted">Password (empty = generate)</label><input type="text" wire:model="sfPassword" autocomplete="off" class="{{ $input }}" /></div>
            @else
                <div class="text-xs text-muted">Password login is off on this server: add an SSH key after creating the user.</div>
            @endif
            <x-button.primary class="!w-fit" type="button" wire:click="createSftpUser" wire:loading.attr="disabled" wire:target="createSftpUser">Create user</x-button.primary>
        </div>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="sfReadonly" /> Read-only (can download but not change files)</label>
    </div>

    @if ($sfKeyFor !== null)
        <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
            <h2 class="font-semibold">Add an SSH key to <span class="font-mono">{{ $account }}_{{ $sfKeyFor }}</span></h2>
            <textarea wire:model="sfKeyText" rows="3" spellcheck="false" class="{{ $input }} font-mono" placeholder="ssh-ed25519 AAAAC3Nz… you@laptop"></textarea>
            <p class="text-xs text-muted">Paste the <strong>public</strong> key (the <span class="font-mono">.pub</span> file, one line). ed25519, ECDSA and RSA from 2048 bits work. Never paste a private key.</p>
            <div class="flex gap-2">
                <x-button.primary class="!w-fit" type="button" wire:click="saveSftpKey" wire:loading.attr="disabled" wire:target="saveSftpKey">Add key</x-button.primary>
                <x-button.secondary class="!w-fit" type="button" wire:click="$set('sfKeyFor', null)">Cancel</x-button.secondary>
            </div>
        </div>
    @endif

    <div class="card overflow-hidden" style="{{ $cardStyle }}">
        <table class="w-full text-sm">
            <tbody>
                @forelse ($users as $u)
                    <tr class="border-b border-neutral align-top" wire:key="sf-{{ $u['label'] }}">
                        <td class="py-3 px-4">
                            <div><span class="font-mono font-semibold">{{ $u['name'] }}</span>
                                @if (!$u['enabled']) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-error/20 text-error">disabled</span> @endif
                                @if ($u['readonly']) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-background text-muted">read-only</span> @endif</div>
                            <div class="text-xs text-muted">folder <span class="font-mono">/{{ $u['path'] }}</span> · {{ $u['has_password'] ? 'password' : 'no password' }} · {{ count($u['keys']) }} key(s)</div>
                            @foreach ($u['keys'] as $k)
                                <div class="text-xs font-mono break-all" wire:key="sk-{{ $u['label'] }}-{{ $k['fingerprint'] }}">{{ $k['type'] }}{{ $k['bits'] ? ' ' . $k['bits'] : '' }} {{ $k['fingerprint'] }} <span class="font-sans text-muted">{{ $k['comment'] }}</span>
                                    <button type="button" class="text-error font-sans cursor-pointer" wire:click="removeSftpKey({{ \Illuminate\Support\Js::from($u['label']) }}, {{ \Illuminate\Support\Js::from($k['fingerprint']) }})" wire:confirm="Remove this key?">remove</button></div>
                            @endforeach
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap">
                            @if ($sftpInfo['password_auth'] ?? true)
                                <button type="button" class="text-primary-600 cursor-pointer mr-2"
                                    x-on:click="let p = prompt('New password for {{ $u['name'] }} (8-64 characters)'); if (p) $wire.setSftpPassword({{ \Illuminate\Support\Js::from($u['label']) }}, p)">Password</button>
                            @endif
                            @if ($u['has_password'] && count($u['keys']) > 0)
                                <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="clearSftpPassword({{ \Illuminate\Support\Js::from($u['label']) }})" wire:confirm="Only SSH keys will work for this user. Continue?">Keys only</button>
                            @endif
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="startSftpKey({{ \Illuminate\Support\Js::from($u['label']) }})">Add key</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2"
                                x-on:click="let p = prompt('New folder for {{ $u['name'] }} (relative to your home, empty = everything)', {{ \Illuminate\Support\Js::from($u['path']) }}); if (p !== null) $wire.changeSftpFolder({{ \Illuminate\Support\Js::from($u['label']) }}, p)">Folder</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="setSftpReadonly({{ \Illuminate\Support\Js::from($u['label']) }}, {{ $u['readonly'] ? 'false' : 'true' }})">{{ $u['readonly'] ? 'Allow writing' : 'Make read-only' }}</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="setSftpEnabled({{ \Illuminate\Support\Js::from($u['label']) }}, {{ $u['enabled'] ? 'false' : 'true' }})">{{ $u['enabled'] ? 'Disable' : 'Enable' }}</button>
                            <button type="button" class="text-error cursor-pointer" wire:click="deleteSftpUser({{ \Illuminate\Support\Js::from($u['label']) }})" wire:confirm="Delete this SFTP user? Your files are not deleted.">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-6 px-4 text-center text-muted">No SFTP users yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">Login activity</h2>
            <x-button.secondary class="!w-fit" type="button" wire:click="loadSftpLog" wire:loading.attr="disabled" wire:target="loadSftpLog">Show recent logins</x-button.secondary>
        </div>
        @if ($sftpLogLines !== [])
            <pre class="text-xs font-mono overflow-x-auto p-3 rounded-md border border-neutral" style="max-height: 20rem; white-space: pre-wrap; word-break: break-all">{{ implode("\n", $sftpLogLines) }}</pre>
        @endif
        <p class="text-xs text-muted">Shows accepted and failed logins of your SFTP users. Repeated wrong passwords are blocked automatically when the server runs fail2ban.</p>
    </div>
@endif
