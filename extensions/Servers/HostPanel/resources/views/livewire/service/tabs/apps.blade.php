@php
    $usable = collect($domains)->filter(fn ($d) => empty($d['redirect']));
    $tools = $gitInfo['tools'] ?? [];
@endphp

@if ($appResult)
    <div class="card p-5 text-sm" style="{{ $cardStyle }}">
        <h2 class="font-semibold mb-2">WordPress is ready</h2>
        <p>Site: <a class="text-primary-600" href="{{ $appResult['url'] }}" target="_blank" rel="noopener">{{ $appResult['url'] }}</a></p>
        <p>Dashboard: <a class="text-primary-600" href="{{ $appResult['admin_url'] }}" target="_blank" rel="noopener">{{ $appResult['admin_url'] }}</a> — log in with the admin user and password you just chose.</p>
        <p class="text-muted text-xs mt-2">Database: <span class="font-mono">{{ $appResult['database'] }}</span> (created for you; it counts toward your database limit).</p>
    </div>
@endif

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Install WordPress</h2>
    @if ($usable->isEmpty())
        <p class="text-sm text-muted">Add a domain first (a domain without a redirect).</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="text-xs text-muted">Domain</label>
                <select wire:model="wpDomain" class="{{ $input }}">@foreach ($usable as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
            </div>
            <div><label class="text-xs text-muted">Sub-folder (optional, e.g. blog)</label><input type="text" wire:model="wpSubdir" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Site title</label><input type="text" wire:model="wpTitle" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Admin user</label><input type="text" wire:model="wpUser" autocomplete="off" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Admin password (8-64 characters)</label><input type="password" wire:model="wpPass" autocomplete="new-password" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">Admin e-mail</label><input type="text" wire:model="wpEmail" class="{{ $input }}" /></div>
        </div>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="wpPublic" /> Let search engines find the site</label>
        <div>
            <x-button.primary class="!w-fit" type="button" wire:click="installWordpress" wire:loading.attr="disabled" wire:target="installWordpress">
                <span wire:loading.remove wire:target="installWordpress">Install WordPress</span><span wire:loading wire:target="installWordpress">Installing — this takes a minute…</span>
            </x-button.primary>
        </div>
        <p class="text-xs text-muted">Needs an empty website folder. The latest WordPress is downloaded from wordpress.org and checked against its published checksum. Keep WordPress, themes and plugins updated from its dashboard.</p>
    @endif
</div>

<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Git deployment</h2>
    @if (empty($tools['git']))
        <p class="text-sm text-muted">Git is not installed on this server.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <div class="md:col-span-2"><label class="text-xs text-muted">Repository (https, public)</label><input type="text" wire:model="gitUrl" placeholder="https://github.com/user/site" class="{{ $input }} font-mono" /></div>
            <div><label class="text-xs text-muted">Branch</label><input type="text" wire:model="gitBranch" class="{{ $input }}" /></div>
            <div><label class="text-xs text-muted">New folder</label><input type="text" wire:model="gitPath" placeholder="public_html/site" class="{{ $input }} font-mono" /></div>
            <x-button.primary class="!w-fit" type="button" wire:click="cloneRepo" wire:loading.attr="disabled" wire:target="cloneRepo">Clone</x-button.primary>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div class="md:col-span-2"><label class="text-xs text-muted">Private repository? Access token (optional)</label><input type="password" wire:model="gitToken" autocomplete="off" class="{{ $input }} font-mono" placeholder="leave empty for public repositories" /></div>
            <div><label class="text-xs text-muted">Token user name (optional)</label><input type="text" wire:model="gitUser" autocomplete="off" class="{{ $input }}" placeholder="x-access-token" /></div>
        </div>
        @if (!empty($tools['composer']))
            <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model="gitComposer" /> Run <span class="font-mono">composer install</span> after each clone / update</label>
        @endif
        <p class="text-xs text-muted">Allowed hosts: {{ implode(', ', $gitInfo['hosts'] ?? []) }}. Use a read-only deploy token for private repositories; it is stored on the server (not shown again, never put into the repository settings) and is deleted when you disconnect. The latest commit is fetched. <strong>Updating replaces local changes in that folder.</strong> Up to {{ $gitInfo['limit'] ?? 5 }} repositories.</p>

        <table class="w-full text-sm">
            <tbody>
                @forelse ($gitInfo['repos'] ?? [] as $r)
                    <tr class="border-b border-neutral align-top" wire:key="g-{{ $r['id'] }}">
                        <td class="py-2 pr-3">
                            <div class="font-mono break-all">{{ $r['path'] }}</div>
                            <div class="text-xs text-muted break-all">{{ $r['url'] }} @ {{ $r['branch'] }}@if ($r['composer']) · composer @endif @if ($r['hook']) · hook on @endif @if (!empty($r['private'])) · private @endif</div>
                            @if (!empty($r['last'])) <div class="text-xs {{ !empty($r['last']['ok']) ? 'text-muted' : 'text-error' }}">last run {{ $when($r['last']['t'] ?? null) }}: {{ !empty($r['last']['ok']) ? 'ok' : 'failed' }}</div> @endif
                        </td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="pullRepo({{ \Illuminate\Support\Js::from($r['id']) }})" wire:confirm="Update from Git? Local changes in {{ $r['path'] }} are replaced." wire:loading.attr="disabled" wire:target="pullRepo">Update now</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-3" wire:click="createHook({{ \Illuminate\Support\Js::from($r['id']) }})">{{ $r['hook'] ? 'New hook URL' : 'Auto-deploy hook' }}</button>
                            @if ($r['hook'])<button type="button" class="text-error cursor-pointer mr-3" wire:click="removeHook({{ \Illuminate\Support\Js::from($r['id']) }})">Hook off</button>@endif
                            <button type="button" class="text-error cursor-pointer" wire:click="removeRepo({{ \Illuminate\Support\Js::from($r['id']) }})" wire:confirm="Disconnect? The files stay.">Disconnect</button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-muted">No repositories connected.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
</div>

<div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Composer</h2>
    @if (empty($tools['composer']))
        <p class="text-sm text-muted">Composer is not installed on this server.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div class="md:col-span-2"><label class="text-xs text-muted">Folder with composer.json</label><input type="text" wire:model="compPath" placeholder="public_html/site" class="{{ $input }} font-mono" /></div>
            <div class="flex flex-wrap gap-2">
                <x-button.secondary class="!w-fit" type="button" wire:click="runComposer('install')" wire:loading.attr="disabled" wire:target="runComposer">Install</x-button.secondary>
                <x-button.secondary class="!w-fit" type="button" wire:click="runComposer('update')" wire:loading.attr="disabled" wire:target="runComposer" wire:confirm="Update all packages within composer.json's version rules?">Update</x-button.secondary>
                <x-button.secondary class="!w-fit" type="button" wire:click="runComposer('dump-autoload')" wire:loading.attr="disabled" wire:target="runComposer">Dump autoload</x-button.secondary>
            </div>
        </div>
        <p class="text-xs text-muted">Runs without dev packages, and without Composer scripts and plugins (for safety). Each run is stopped after 15 minutes.</p>
    @endif
</div>

@if ($appLog)
    <div class="card p-5" style="{{ $cardStyle }}">
        <h3 class="font-semibold mb-2">Output</h3>
        <pre class="text-xs font-mono overflow-x-auto p-3 rounded-md border border-neutral" style="max-height: 20rem; white-space: pre-wrap; word-break: break-all">{{ $appLog }}</pre>
    </div>
@endif


@php
    $appsApi = (int) ($caps['api'] ?? 1) >= 4;
    $appList = $appsInfo['apps'] ?? [];
    $appTools = $appsInfo['tools'] ?? [];
@endphp
@if ($appsApi)
<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">Node.js and Python apps</h2>
    @if (($appsInfo['limit'] ?? 0) < 1)
        <p class="text-sm text-muted">App hosting is not included in your plan.</p>
    @else
        <p class="text-xs text-muted">Long-running apps ({{ count($appList) }} of {{ $appsInfo['limit'] }}). Each app gets up to {{ $appsInfo['memory_mb'] ?? '' }} MB of memory and {{ $appsInfo['cpu_pct'] ?? '' }}% of a CPU core; if it uses more memory it is stopped and restarted. Your app must listen on the port in the <span class="font-mono">PORT</span> environment variable (or use <span class="font-mono">{port}</span> in the arguments) and is shown on a domain through the web server.</p>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div><label class="text-xs text-muted">Name</label><input type="text" wire:model="appName" placeholder="shop-api" class="{{ $input }}" /></div>
            <div>
                <label class="text-xs text-muted">Runtime</label>
                <select wire:model.live="appRuntime" class="{{ $input }}">
                    <option value="node" @disabled(empty($appTools['node']))>Node.js{{ empty($appTools['node']) ? ' (not installed)' : '' }}</option>
                    <option value="python" @disabled(empty($appTools['python']))>Python{{ empty($appTools['python']) ? ' (not installed)' : '' }}</option>
                </select>
            </div>
            <div><label class="text-xs text-muted">App folder</label><input type="text" wire:model="appDir" placeholder="apps/shop" class="{{ $input }} font-mono" /></div>
            <div><label class="text-xs text-muted">Start file</label><input type="text" wire:model="appScript" placeholder="{{ $appRuntime === 'node' ? 'server.js' : 'app.py' }}" class="{{ $input }} font-mono" /></div>
            @if ($appRuntime === 'python')
                <div><label class="text-xs text-muted">…or Python module (e.g. uvicorn, gunicorn)</label><input type="text" wire:model="appModule" class="{{ $input }} font-mono" /></div>
            @endif
            <div class="md:col-span-2"><label class="text-xs text-muted">Arguments (space separated, optional)</label><input type="text" wire:model="appArgs" placeholder="main:app --port {port}" class="{{ $input }} font-mono" /></div>
            <x-button.primary class="!w-fit" type="button" wire:click="createApp" wire:loading.attr="disabled" wire:target="createApp">Create app</x-button.primary>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label class="text-xs text-muted">Domain to publish an app on</label>
                <select wire:model="appDomain" class="{{ $input }}">@foreach ($usable as $d)<option value="{{ $d['domain'] }}">{{ $d['domain'] }}</option>@endforeach</select>
            </div>
        </div>

        <table class="w-full text-sm">
            <tbody>
                @forelse ($appList as $a)
                    @php($stt = $a['status']['state'] ?? 'unknown')
                    <tr class="border-b border-neutral align-top" wire:key="app-{{ $a['id'] }}">
                        <td class="py-2 pr-3">
                            <div><span class="font-semibold">{{ $a['name'] }}</span> <span class="text-xs text-muted">{{ $a['runtime'] === 'node' ? 'Node.js' : 'Python' }} · port {{ $a['port'] }}</span>
                                <span class="ml-1 px-2 py-0.5 text-xs font-semibold rounded-full {{ $stt === 'active' ? 'bg-success/20 text-success' : ($stt === 'failed' ? 'bg-error/20 text-error' : 'bg-background text-muted') }}">{{ $stt }}</span></div>
                            <div class="text-xs text-muted font-mono break-all">{{ $a['dir'] }} · {{ $a['module'] !== '' ? '-m ' . $a['module'] : $a['script'] }} {{ implode(' ', $a['args']) }}</div>
                            <div class="text-xs text-muted">
                                @if (!empty($a['status']['memory'])) memory {{ $bytes($a['status']['memory']) }} · @endif
                                @if (($a['status']['restarts'] ?? 0) > 0) restarted {{ $a['status']['restarts'] }}× · @endif
                                @forelse ($a['domains'] as $dm) shown on <span class="font-mono">{{ $dm }}</span> <button type="button" class="text-error cursor-pointer" wire:click="detachApp({{ \Illuminate\Support\Js::from($dm) }})" wire:confirm="Show the website folder on {{ $dm }} again?">unlink</button> @empty not published on a domain yet @endforelse
                            </div>
                        </td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="attachApp({{ \Illuminate\Support\Js::from($a['id']) }})" wire:loading.attr="disabled" wire:target="attachApp">Use for domain</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="controlApp({{ \Illuminate\Support\Js::from($a['id']) }}, 'restart')" wire:loading.attr="disabled" wire:target="controlApp">Restart</button>
                            @if ($a['enabled'])
                                <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="controlApp({{ \Illuminate\Support\Js::from($a['id']) }}, 'stop')">Stop</button>
                            @else
                                <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="controlApp({{ \Illuminate\Support\Js::from($a['id']) }}, 'start')">Start</button>
                            @endif
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="appDeps({{ \Illuminate\Support\Js::from($a['id']) }})" wire:loading.attr="disabled" wire:target="appDeps" wire:confirm="Install the packages from package.json / requirements.txt now?">Install packages</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="editAppEnv({{ \Illuminate\Support\Js::from($a['id']) }})">Variables</button>
                            <button type="button" class="text-primary-600 cursor-pointer mr-2" wire:click="showAppLog({{ \Illuminate\Support\Js::from($a['id']) }})">Log</button>
                            <button type="button" class="text-error cursor-pointer" wire:click="deleteApp({{ \Illuminate\Support\Js::from($a['id']) }})" wire:confirm="Delete this app? Its files stay.">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-muted">No apps yet.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($appEnvFor !== null)
            <div class="{{ $box }} flex flex-col gap-2">
                <label class="text-xs text-muted">Environment variables of this app (NAME=value per line, up to 20; PORT and HOST are set for you)</label>
                <textarea wire:model="appEnvText" rows="5" spellcheck="false" class="{{ $input }} font-mono"></textarea>
                <div class="flex gap-2">
                    <x-button.primary class="!w-fit" type="button" wire:click="saveAppEnv" wire:loading.attr="disabled" wire:target="saveAppEnv">Save and restart</x-button.primary>
                    <x-button.secondary class="!w-fit" type="button" wire:click="$set('appEnvFor', null)">Cancel</x-button.secondary>
                </div>
            </div>
        @endif
        @if ($appLogFor !== null)
            <div class="{{ $box }}">
                <div class="flex items-center justify-between mb-2"><span class="text-sm font-medium">App log (last 200 lines)</span>
                    <button type="button" class="text-sm text-primary-600 cursor-pointer" wire:click="$set('appLogFor', null)">Close</button></div>
                <pre class="text-xs font-mono overflow-x-auto" style="max-height: 20rem; white-space: pre-wrap; word-break: break-all">{{ implode("\n", $appLogLines) ?: 'The log is empty.' }}</pre>
            </div>
        @endif
        <p class="text-xs text-muted">Apps are isolated: they run as your own Linux user, can only write inside your home folder and cannot see other accounts. They are stopped when the service is suspended.</p>
    @endif
</div>
@endif
