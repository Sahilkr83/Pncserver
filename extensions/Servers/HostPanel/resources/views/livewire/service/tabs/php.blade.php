<div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
    <h2 class="font-semibold">PHP version and settings</h2>
    @if (($phpInfo['versions'] ?? []) === [])
        <p class="text-sm text-muted">Could not load the PHP settings. Press Refresh to try again.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="text-xs text-muted">PHP version</label>
                <select wire:model="phpVersion" class="{{ $input }}">
                    @foreach ($phpInfo['versions'] as $v)
                        <option value="{{ $v }}">PHP {{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-muted">memory_limit (up to {{ $phpInfo['limits']['memory_mb'] ?? '' }}M)</label>
                <input type="text" wire:model="phpMemory" placeholder="256M" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">max_execution_time (seconds, up to {{ $phpInfo['limits']['exec_seconds'] ?? '' }})</label>
                <input type="text" wire:model="phpExec" placeholder="60" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">upload_max_filesize (up to {{ $phpInfo['limits']['upload_mb'] ?? '' }}M)</label>
                <input type="text" wire:model="phpUpload" placeholder="64M" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">post_max_size (at least upload_max_filesize)</label>
                <input type="text" wire:model="phpPost" placeholder="64M" class="{{ $input }}" />
            </div>
            <div>
                <label class="text-xs text-muted">max_input_vars (up to {{ $phpInfo['limits']['input_vars'] ?? '' }})</label>
                <input type="text" wire:model="phpVars" placeholder="3000" class="{{ $input }}" />
            </div>
        </div>
        <div>
            <x-button.primary class="!w-fit" type="button" wire:click="savePhp" wire:loading.attr="disabled" wire:target="savePhp">
                <span wire:loading.remove wire:target="savePhp">Save PHP settings</span><span wire:loading wire:target="savePhp">Applying…</span>
            </x-button.primary>
        </div>
        <p class="text-xs text-muted">
            These apply to all websites on this account and take effect immediately. Sizes are written like <span class="font-mono">128M</span>.
            Switching the PHP version restarts your PHP workers for a moment — check that your site supports the new version first.
            PHP errors are written to <span class="font-mono">logs/php-error.log</span> (see Logs &amp; stats). At most {{ $limits['processes'] }} PHP process(es) run at the same time on your plan.
        </p>
    @endif
</div>

@if ((int) ($caps['api'] ?? 1) >= 2)
    <div class="card p-5 flex flex-col gap-3" style="{{ $cardStyle }}">
        <h2 class="font-semibold">Environment variables</h2>
        <p class="text-xs text-muted">One <span class="font-mono">NAME=value</span> per line (A-Z, 0-9 and _; up to 30). They are available to your PHP websites through <span class="font-mono">getenv()</span> and <span class="font-mono">$_ENV</span> — handy for application keys and database settings. Values may use letters, digits, spaces and <span class="font-mono">_ . : / @ + = , # % -</span>. They are stored on the server unencrypted, so do not put anything here you would not put in a config file in your home folder.</p>
        <textarea wire:model="envText" rows="6" spellcheck="false" class="{{ $input }} font-mono" placeholder="APP_ENV=production&#10;DB_HOST=localhost"></textarea>
        <div><x-button.primary class="!w-fit" type="button" wire:click="saveEnv" wire:loading.attr="disabled" wire:target="saveEnv">Save variables</x-button.primary></div>
    </div>
@endif
