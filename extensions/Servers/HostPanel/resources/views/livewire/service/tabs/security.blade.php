<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Password-protected folders</h2>
    @if ($domains === [])
        <p class="text-sm text-muted">Add a domain first.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Domain</label>
                <select wire:model="protDomain" class="{{ $input }}">@foreach ($domains as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
            </div>
            <div><label class="text-xs text-muted">Folder (URL path)</label><input type="text" wire:model="protPath" placeholder="/private/" class="{{ $input }} font-mono" /></div>
            <div><label class="text-xs text-muted">User name</label><input type="text" wire:model="protUser" autocomplete="off" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Password</label><input type="text" wire:model="protPass" autocomplete="off" class="{{ $input }}" /></div>
            <x-button.primary class="!w-fit" type="button" wire:click="addProtect" wire:loading.attr="disabled" wire:target="addProtect">Protect / add user</x-button.primary>
        </div>
        <p class="text-xs text-muted">Visitors of that part of the website must log in with one of the users. Inside a protected folder, files are served normally and requests for pages that do not exist are handed to the folder's own <span class="font-mono">index.php</span> (so WordPress and other front-controller apps work there).</p>
    @endif

    <table class="w-full text-sm">
        <tbody>
            @forelse ($protRules as $p)
                <tr class="border-b border-neutral align-top" wire:key="pr-{{ $p['id'] }}">
                    <td class="py-2 pr-3 font-mono break-all">{{ $p['domain'] }}{{ $p['path'] }}</td>
                    <td class="py-2 pr-3">
                        @foreach ($p['users'] as $u)
                            <span class="inline-block mr-2">{{ $u }} <button type="button" class="text-error cursor-pointer text-xs" wire:click="removeProtect({{ \Illuminate\Support\Js::from($p['id']) }}, {{ \Illuminate\Support\Js::from($u) }})" wire:confirm="Remove user {{ $u }}?">remove</button></span>
                        @endforeach
                    </td>
                    <td class="py-2 text-right"><button type="button" class="text-error cursor-pointer" wire:click="removeProtect({{ \Illuminate\Support\Js::from($p['id']) }})" wire:confirm="Remove the protection from this folder?">Unprotect</button></td>
                </tr>
            @empty
                <tr><td class="py-3 text-muted">No protected folders yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card p-5 text-sm text-muted" style="{{ $cardStyle }}">
    <h2 class="font-semibold text-base text-inherit mb-2">More protection</h2>
    <ul class="list-disc pl-5 flex flex-col gap-1">
        <li>Hotlink protection, directory listing and IP allow / block lists: <button type="button" class="text-primary-600 cursor-pointer" wire:click="setTab('domains')">Domains → Manage</button>.</li>
        <li>Your files, processes and databases are isolated from other customers on the server.</li>
    </ul>
</div>


@if ((int) ($caps['api'] ?? 1) >= 8)
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Malware scan</h2>
                <p class="text-xs text-muted">Scans all your files with ClamAV. Runs automatically about once a week; last finished: {{ !empty($malwareInfo['finished']) ? $when($malwareInfo['finished']) : 'never' }}.</p>
            </div>
            @if (!empty($malwareInfo['available']))
                <x-button.primary class="!w-fit" type="button" wire:click="scanMalware" wire:loading.attr="disabled" wire:target="scanMalware" :disabled="!empty($malwareInfo['running'])">
                    {{ !empty($malwareInfo['running']) ? 'Scanning…' : 'Scan now' }}
                </x-button.primary>
            @endif
        </div>
        @if (empty($malwareInfo['available']))
            <p class="text-sm text-muted">The scanner is not installed on this server.</p>
        @elseif (($malwareInfo['state'] ?? '') === 'error')
            <p class="text-sm text-error">{{ $malwareInfo['error'] ?? 'The last scan could not be completed.' }}</p>
        @elseif (($malwareInfo['state'] ?? '') === 'done' && empty($malwareInfo['found']))
            <p class="text-sm text-success">✓ Nothing suspicious found in the last scan.</p>
        @endif
        @if (!empty($malwareInfo['found']))
            <table class="w-full text-sm">
                <tbody>
                    @foreach ($malwareInfo['found'] as $f)
                        <tr class="border-b border-neutral align-top" wire:key="mw-{{ $f['id'] }}">
                            <td class="py-2 pr-3"><span class="font-mono break-all">{{ $f['path'] }}</span><div class="text-xs text-error">{{ $f['sig'] }}</div></td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="malwareAction({{ \Illuminate\Support\Js::from($f['id']) }}, 'quarantine')">Quarantine</button>
                                <button type="button" class="text-error cursor-pointer mr-3" wire:click="malwareAction({{ \Illuminate\Support\Js::from($f['id']) }}, 'delete')" wire:confirm="Delete this file permanently?">Delete</button>
                                <button type="button" class="text-muted cursor-pointer" wire:click="malwareAction({{ \Illuminate\Support\Js::from($f['id']) }}, 'ignore')" wire:confirm="Mark as safe and stop showing it?">It is safe</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="text-xs text-muted">Quarantine moves the file to <span class="font-mono">.quarantine</span> in your home folder, unreadable. A cleaned file can come back if the cause is not fixed: update your CMS and plugins, change all passwords (hosting, database, WordPress admins, SFTP).</p>
        @endif
    </div>

    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">WordPress and PHP check</h2>
                <p class="text-xs text-muted">Compares WordPress core files with the official checksums, lists plugins that have a newer version and shows if your PHP version still gets security fixes. Needs the server to reach wordpress.org.</p>
            </div>
            <x-button.secondary class="!w-fit" type="button" wire:click="runSiteReport" wire:loading.attr="disabled" wire:target="runSiteReport">
                <span wire:loading.remove wire:target="runSiteReport">Run check</span><span wire:loading wire:target="runSiteReport">Checking…</span>
            </x-button.secondary>
        </div>
        @if ($siteReport !== [])
            <p class="text-sm">PHP {{ $siteReport['php']['version'] ?? '' }}: <span class="{{ ($siteReport['php']['status'] ?? '') === 'supported' ? 'text-success' : 'text-warning' }}">{{ $siteReport['php']['status'] ?? '' }}</span>
                @if (($siteReport['php']['status'] ?? '') !== 'supported') — change it in the PHP tab after checking your site works with a newer version. @endif</p>
            @forelse ($siteReport['sites'] ?? [] as $site)
                <div class="{{ $box }} text-sm" wire:key="wp-{{ md5($site['path']) }}">
                    <div class="font-medium">WordPress in <span class="font-mono">/{{ $site['path'] }}</span> — version {{ $site['version'] }}@if ($site['latest']) (latest {{ $site['latest'] }})@endif</div>
                    @php($core = $site['core'])
                    <div class="{{ $core === 'ok' ? 'text-success' : ($core === 'unknown' ? 'text-muted' : 'text-warning') }}">
                        @if ($core === 'ok') ✓ Core files match the official ones.
                        @elseif ($core === 'unknown') Core files could not be compared (no connection to wordpress.org).
                        @else
                            @if (str_contains($core, 'outdated')) ⚠ A newer WordPress version is available — update it from the WordPress dashboard. @endif
                            @if (str_contains($core, 'modified')) ⚠ Core files differ from the official ones (can be a hack or a manual edit). @endif
                        @endif
                    </div>
                    @if (!empty($site['modified']))<div class="text-xs mt-1">Changed: <span class="font-mono break-all">{{ implode(', ', $site['modified']) }}</span></div>@endif
                    @if (!empty($site['extra']))<div class="text-xs mt-1">Unknown files in core folders: <span class="font-mono break-all">{{ implode(', ', $site['extra']) }}</span></div>@endif
                    @php($old = collect($site['plugins'])->where('outdated', true))
                    @if ($old->isNotEmpty())
                        <div class="text-xs mt-2 text-warning">Plugins with updates: @foreach ($old as $pl) <span class="font-mono">{{ $pl['slug'] }} {{ $pl['version'] }} → {{ $pl['latest'] }}</span>@if (!$loop->last), @endif @endforeach</div>
                    @elseif (!empty($site['plugins']))
                        <div class="text-xs mt-2 text-muted">{{ count($site['plugins']) }} plugin(s) checked, none outdated (plugins not listed on wordpress.org cannot be checked).</div>
                    @endif
                </div>
            @empty
                <p class="text-sm text-muted">No WordPress installation found in your website folders.</p>
            @endforelse
        @endif
    </div>
@endif
