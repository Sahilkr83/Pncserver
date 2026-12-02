@php
    $sites = $sitesInfo['sites'] ?? [];
    $staging = $sitesInfo['staging'] ?? [];
    $points = $sitesInfo['points'] ?? [];
    $usable = collect($domains)->filter(fn ($d) => empty($d['redirect']) && empty($d['app']));
@endphp

@if ($siteResult)
    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-2">Your staging copy is ready</h2>
        <p>Address: <a class="text-primary-600" href="{{ $siteResult['url'] }}" target="_blank" rel="noopener">{{ $siteResult['url'] }}</a></p>
        @if ($siteResult['password'] !== '')
            <p class="mt-1">It is password-protected. User <span class="font-mono">{{ $siteResult['user'] }}</span> · password <span class="font-mono select-all">{{ $siteResult['password'] }}</span> <span class="text-xs text-muted">(shown once; you can change it in the Security tab)</span></p>
        @endif
        <p class="text-xs text-muted mt-2">Search engines are told to stay away. The copy has its own database and cannot change your live site. Emails sent by plugins from the copy are real — switch such plugins off there.</p>
    </div>
@endif

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Your WordPress sites</h2>
    @if ($sites === [])
        <p class="text-sm text-muted">No WordPress installation was found in your website folders. Install one in the Apps tab or import a site below.</p>
    @else
        @if (empty($sitesInfo['wpcli']))
            <p class="text-xs text-warning">Updates need WP-CLI, which is not installed on this server yet. Staging copies and restore points do not need it.</p>
        @endif
        <table class="w-full text-sm">
            <tbody>
                @foreach ($sites as $s)
                    <tr class="border-b border-neutral align-top" wire:key="ws-{{ md5($s['path']) }}">
                        <td class="py-2 pr-3"><span class="font-mono">/{{ $s['path'] }}</span><div class="text-xs text-muted">WordPress {{ $s['version'] }} · database <span class="font-mono">{{ $s['db'] }}</span></div></td>
                        <td class="py-2 text-right whitespace-nowrap">
                            @if (!empty($sitesInfo['wpcli']))
                                @foreach (['core' => 'Update WordPress', 'plugins' => 'Update plugins', 'themes' => 'Update themes', 'all' => 'Update everything'] as $k => $label)
                                    <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="updateSite({{ \Illuminate\Support\Js::from($s['path']) }}, '{{ $k }}')" wire:loading.attr="disabled" wire:target="updateSite"
                                        wire:confirm="A restore point is created first, then {{ strtolower($label) }}. This can take a few minutes. Continue?">{{ $label }}</button>
                                @endforeach
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="text-xs text-muted">Before every update a restore point is made (site files without uploads and caches, plus the database). Only the newest 2 are kept; they use space outside your quota.</p>
    @endif
</div>

@if ($points !== [])
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Restore points</h2>
        <table class="w-full text-sm">
            <tbody>
                @foreach ($points as $pt)
                    <tr class="border-b border-neutral" wire:key="pt-{{ $pt['id'] }}">
                        <td class="py-2 pr-3"><span class="font-mono">/{{ $pt['path'] }}</span> <span class="text-muted">· WordPress {{ $pt['version'] }} · {{ $when($pt['created']) }} · {{ $bytes($pt['size']) }}</span></td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="restorePoint({{ \Illuminate\Support\Js::from($pt['id']) }})" wire:loading.attr="disabled" wire:target="restorePoint"
                                wire:confirm="Put the site back to this point? WordPress core, plugins, themes and the database go back to that state; changes made since are lost. Uploads stay.">Restore</button>
                            <button type="button" class="text-error cursor-pointer" wire:click="deletePoint({{ \Illuminate\Support\Js::from($pt['id']) }})" wire:confirm="Delete this restore point?">Delete</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Staging copy <span class="text-sm text-muted font-normal">({{ count($staging) }} of {{ $sitesInfo['staging_limit'] ?? 0 }})</span></h2>
    @if (($sitesInfo['staging_limit'] ?? 0) < 1)
        <p class="text-sm text-muted">Staging copies are not included in your plan.</p>
    @elseif ($sites === [])
        <p class="text-sm text-muted">Needs a WordPress site.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="text-xs text-muted">Copy this site</label>
                <select wire:model="stgSource" class="{{ $input }}">@foreach ($sites as $s)<option value="{{ $s['path'] }}">/{{ $s['path'] }}</option>@endforeach</select>
            </div>
            <div>
                <label class="text-xs text-muted">Put the copy on</label>
                <select wire:model="stgDomain" class="{{ $input }}">@foreach ($usable as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
            </div>
            <div><label class="text-xs text-muted">Folder name</label><input type="text" wire:model="stgSub" class="{{ $input }}" /></div>
            <x-button.primary class="!w-fit" type="button" wire:click="createStaging" wire:loading.attr="disabled" wire:target="createStaging">
                <span wire:loading.remove wire:target="createStaging">Create copy</span><span wire:loading wire:target="createStaging">Copying — this can take a while…</span>
            </x-button.primary>
        </div>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="stgProtect" /> Protect the copy with a password (recommended)</label>
        <p class="text-xs text-muted">The copy lives at <span class="font-mono">https://your-domain/folder</span>; no DNS or SSL setup is needed. Addresses inside the database are rewritten (including serialized data). There is no one-click "publish": copy changes over by hand, or export/import with a plugin.</p>
        <table class="w-full text-sm">
            <tbody>
                @foreach ($staging as $r)
                    <tr class="border-b border-neutral" wire:key="sg-{{ $r['id'] }}">
                        <td class="py-2 pr-3"><a class="text-primary-600 break-all" href="{{ $r['url'] }}" target="_blank" rel="noopener">{{ $r['url'] }}</a> <span class="text-xs text-muted">· copy of /{{ $r['source'] }} · {{ $when($r['created']) }}</span></td>
                        <td class="py-2 text-right"><button type="button" class="text-error cursor-pointer" wire:click="deleteStaging({{ \Illuminate\Support\Js::from($r['id']) }})" wire:confirm="Delete this staging copy with its files and database?">Delete</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Move a website here (migration)</h2>
    <p class="text-xs text-muted">1. Export your site at the old host (a backup .zip / .tar.gz of the website files and an .sql or .sql.gz export of the database). 2. Upload both with the Files tab or SFTP. 3. Fill in the form: the files are unpacked into a new folder, a database is created and the SQL file is imported; a WordPress <span class="font-mono">wp-config.php</span> is updated to the new database automatically.</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><label class="text-xs text-muted">Site archive (file in your home)</label><input type="text" wire:model="migArchive" placeholder="backup.zip" class="{{ $input }} font-mono" /></div>
        <div><label class="text-xs text-muted">Unpack into a new folder</label><input type="text" wire:model="migDest" placeholder="public_html/newsite.com" class="{{ $input }} font-mono" /></div>
        <div><label class="text-xs text-muted">Database file (optional)</label><input type="text" wire:model="migSql" placeholder="database.sql.gz" class="{{ $input }} font-mono" /></div>
        <div><label class="text-xs text-muted">Name for the new database (optional)</label><input type="text" wire:model="migDb" placeholder="site" class="{{ $input }}" /></div>
        <div><label class="text-xs text-muted">Old site address (to replace, optional)</label><input type="text" wire:model="migOldUrl" placeholder="https://old-host-name.com" class="{{ $input }} font-mono" /></div>
        <div><label class="text-xs text-muted">New site address</label><input type="text" wire:model="migNewUrl" placeholder="https://your-domain.com" class="{{ $input }} font-mono" /></div>
    </div>
    <div>
        <x-button.primary class="!w-fit" type="button" wire:click="importSite" wire:loading.attr="disabled" wire:target="importSite" wire:confirm="Unpack the archive and import the database now?">
            <span wire:loading.remove wire:target="importSite">Import site</span><span wire:loading wire:target="importSite">Importing — this can take a while…</span>
        </x-button.primary>
    </div>
    <p class="text-xs text-muted">Then add the domain in the Domains tab and set its folder to the new folder, or point the existing domain's folder there. Dumps with <span class="font-mono">DEFINER=</span> clauses for views or triggers can fail to import.</p>
</div>

@if ($appLog)
    <div class="card p-5" style="{{ $cardStyle }}">
        <h3 class="font-semibold mb-2">Output</h3>
        <pre class="text-xs font-mono overflow-x-auto p-3 rounded-md border border-neutral" style="max-height: 20rem; white-space: pre-wrap; word-break: break-all">{{ $appLog }}</pre>
    </div>
@endif
