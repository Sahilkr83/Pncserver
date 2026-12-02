<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Create a database</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
        <div>
            <label class="text-xs text-muted">Name (a-z, 0-9, _) — prefixed with <span class="font-mono">{{ $account }}_</span></label>
            <input type="text" wire:model="dbName" placeholder="blog" class="{{ $input }}" />
        </div>
        <div>
            <label class="text-xs text-muted">Password (leave empty to generate)</label>
            <input type="text" wire:model="dbPassword" autocomplete="off" class="{{ $input }}" />
        </div>
        <x-button.primary class="!w-fit" type="button" wire:click="createDatabase" wire:loading.attr="disabled" wire:target="createDatabase">Create database</x-button.primary>
    </div>
    <p class="text-xs text-muted">Each database gets a user with the same name. Connect from your site with host <span class="font-mono">localhost</span>.</p>
</div>

@if ($pmaUrl !== '' && !empty($caps['pma']) && $databases !== [])
    <div class="card p-5 flex flex-wrap items-center justify-between gap-3" style="{{ $cardStyle }}">
        <div>
            <h2 class="font-semibold">phpMyAdmin</h2>
            <p class="text-sm text-muted">Browse and edit your databases in the browser. You are signed in automatically; the temporary login is limited to your own databases and ends after a while.</p>
        </div>
        <x-button.primary class="!w-fit" type="button" wire:click="openPhpMyAdmin" wire:loading.attr="disabled" wire:target="openPhpMyAdmin">Open phpMyAdmin</x-button.primary>
    </div>
@endif

@php($lockedDbs = collect($databases)->where('locked', true))
@if ($lockedDbs->isNotEmpty())
    <div class="rounded-lg border border-warning bg-warning/10 p-3 text-sm text-warning flex flex-wrap items-center justify-between gap-2">
        <span>Over the size limit ({{ $dbLimitMb }} MB) — writing is paused for: <span class="font-mono">{{ $lockedDbs->pluck('name')->implode(', ') }}</span>. Delete or drop data, export what you do not need, then check again.</span>
        <x-button.secondary class="!w-fit" type="button" wire:click="recheckLimits" wire:loading.attr="disabled" wire:target="recheckLimits">Check again</x-button.secondary>
    </div>
@endif

<div class="card overflow-hidden" style="{{ $cardStyle }}">
    <table class="w-full text-sm">
        <thead><tr class="text-left text-muted border-b border-neutral">
            <th class="py-2 px-4 font-medium">Database / user</th><th class="py-2 px-4 font-medium">Size{{ $dbLimitMb > 0 ? ' (limit ' . $dbLimitMb . ' MB)' : '' }}</th><th class="py-2 px-4 font-medium text-right">Actions</th>
        </tr></thead>
        <tbody>
            @forelse ($databases as $db)
                <tr class="border-b border-neutral" wire:key="db-{{ $db['name'] }}">
                    <td class="py-2 px-4 font-mono">{{ $db['name'] }}@if (!empty($db['locked'])) <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-warning/20 text-warning font-sans">read-only</span>@endif</td>
                    <td class="py-2 px-4 text-muted">{{ $bytes($db['size'] ?? 0) }}</td>
                    <td class="py-2 px-4 text-right whitespace-nowrap">
                        <a class="text-primary-600 mr-3" href="{{ route('hostpanel.databases.export', ['service' => $serviceId, 'name' => $db['name']]) }}">Export (.sql.gz)</a>
                        <button type="button" class="text-primary-600 cursor-pointer mr-3"
                            x-on:click="let p = prompt('New password for {{ $db['name'] }} (8-64 characters)'); if (p) $wire.changeDatabasePassword({{ \Illuminate\Support\Js::from($db['name']) }}, p)">Change password</button>
                        <button type="button" class="text-error cursor-pointer"
                            wire:click="deleteDatabase({{ \Illuminate\Support\Js::from($db['name']) }})"
                            wire:confirm="Delete database {{ $db['name'] }} and all its data?">Delete</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3" class="py-6 text-center text-muted">No databases yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($databases !== [])
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Import an SQL file</h2>
        <p class="text-xs text-muted">Upload a <span class="font-mono">.sql</span> or <span class="font-mono">.sql.gz</span> file with the Files tab first, then enter its path. It runs with access to the chosen database only. Dumps that contain <span class="font-mono">DEFINER=</span> clauses for other users (views, triggers, routines) can fail — remove those clauses and try again.</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Into database</label>
                <select wire:model="importDb" class="{{ $input }}">@foreach ($databases as $db)<option value="{{ $db['name'] }}">{{ $db['name'] }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-xs text-muted">File (relative to your home folder)</label>
                <input type="text" wire:model="importPath" placeholder="backup.sql.gz" class="{{ $input }} font-mono" />
            </div>
            <x-button.primary class="!w-fit" type="button" wire:click="importSql" wire:loading.attr="disabled" wire:target="importSql"
                wire:confirm="Run this SQL file against the database? Existing tables with the same names may be overwritten.">
                <span wire:loading.remove wire:target="importSql">Import</span><span wire:loading wire:target="importSql">Importing…</span>
            </x-button.primary>
        </div>
    </div>
@endif

@if ($dbUserMeta !== [] && ($dbUserMeta['limit'] ?? 0) > 0)
    <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Extra database users <span class="text-sm text-muted font-normal">({{ count($dbUsers) }} of {{ $dbUserMeta['limit'] }})</span></h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">User name (a-z, 0-9) — becomes <span class="font-mono">{{ $account }}u_name</span></label>
                <input type="text" wire:model="dbuLabel" placeholder="reports" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">Password (empty = generate)</label>
                <input type="text" wire:model="dbuPassword" autocomplete="off" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">Allowed from</label>
                <input type="text" wire:model="dbuHost" @disabled(!($dbUserMeta['remote'] ?? false)) class="{{ $input }} font-mono" placeholder="localhost" />
            </div>
            <x-button.primary class="!w-fit" type="button" wire:click="createDbUser" wire:loading.attr="disabled" wire:target="createDbUser">Create user</x-button.primary>
        </div>
        <p class="text-xs text-muted">
            @if ($dbUserMeta['remote'] ?? false)
                Enter <span class="font-mono">localhost</span> or one public IPv4 address that may connect to the server's MySQL port.
            @else
                Remote database access is not enabled on this server, so users can only connect from the server itself (<span class="font-mono">localhost</span>).
            @endif
        </p>

        @if ($dbUsers !== [])
            <table class="w-full text-sm">
                <thead><tr class="text-left text-muted border-b border-neutral"><th class="py-2 pr-4 font-medium">User</th><th class="py-2 pr-4 font-medium">Access</th><th class="py-2 font-medium text-right">Actions</th></tr></thead>
                <tbody>
                    @foreach ($dbUsers as $u)
                        <tr class="border-b border-neutral align-top" wire:key="dbu-{{ $u['name'] }}">
                            <td class="py-2 pr-4 font-mono">{{ $u['name'] }}<div class="font-sans text-xs text-muted">from {{ $u['host'] }}</div></td>
                            <td class="py-2 pr-4">
                                @forelse ($u['grants'] as $gdb => $label)
                                    <div class="font-mono text-xs">{{ $gdb }} <span class="font-sans text-muted">({{ $label }})</span>
                                        <button type="button" class="text-error font-sans cursor-pointer ml-1" wire:click="revokeAccess({{ \Illuminate\Support\Js::from($u['name']) }}, {{ \Illuminate\Support\Js::from($gdb) }})">remove</button></div>
                                @empty
                                    <span class="text-muted text-xs">No database access yet</span>
                                @endforelse
                            </td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3"
                                    x-on:click="let p = prompt('New password for {{ $u['name'] }} (8-64 characters)'); if (p) $wire.changeDbUserPassword({{ \Illuminate\Support\Js::from($u['name']) }}, p)">Change password</button>
                                <button type="button" class="text-error cursor-pointer" wire:click="deleteDbUser({{ \Illuminate\Support\Js::from($u['name']) }})" wire:confirm="Delete this database user?">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($databases !== [])
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end border-t border-neutral pt-4">
                    <div>
                        <label class="text-xs text-muted">Give user</label>
                        <select wire:model="grantUser" class="{{ $input }}"><option value="">Choose…</option>@foreach ($dbUsers as $u)<option value="{{ $u['name'] }}">{{ $u['name'] }}</option>@endforeach</select>
                    </div>
                    <div>
                        <label class="text-xs text-muted">Access to database</label>
                        <select wire:model="grantDb" class="{{ $input }}">@foreach ($databases as $db)<option value="{{ $db['name'] }}">{{ $db['name'] }}</option>@endforeach</select>
                    </div>
                    <div>
                        <label class="text-xs text-muted">Permissions</label>
                        <select wire:model="grantPreset" class="{{ $input }}">
                            <option value="read">Read only</option>
                            <option value="readwrite">Read and write data</option>
                            <option value="all">Everything (manage structure too)</option>
                        </select>
                    </div>
                    <x-button.secondary class="!w-fit" type="button" wire:click="grantAccess" wire:loading.attr="disabled" wire:target="grantAccess">Save permissions</x-button.secondary>
                </div>
            @endif
        @endif
    </div>
@endif
