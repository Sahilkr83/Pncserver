@if ($tab === 'cron')
    @if (($cronMeta['limit'] ?? 0) === 0)
        <div class="{{ $box }} text-sm text-muted">Cron jobs are not included in your plan.</div>
    @else
        <div class="card p-5 flex flex-col gap-4" style="{{ $cardStyle }}">
            <h2 class="font-semibold">Add a cron job</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="text-xs text-muted">Run</label>
                    <select wire:model.live="cronPreset" class="{{ $input }}">
                        <option value="5min">Every 5 minutes</option>
                        <option value="15min">Every 15 minutes</option>
                        <option value="30min">Every 30 minutes</option>
                        <option value="hourly">Every hour</option>
                        <option value="daily">Every day at 03:00</option>
                        <option value="weekly">Every Sunday at 03:00</option>
                        <option value="monthly">Monthly (1st, 03:00)</option>
                        <option value="custom">Custom…</option>
                    </select>
                </div>
                @if ($cronPreset === 'custom')
                    <div class="md:col-span-2">
                        <label class="text-xs text-muted">Schedule: minute hour day month weekday (at most every {{ $cronMeta['min_interval'] ?? 5 }} minutes)</label>
                        <input type="text" wire:model="cronCustom" placeholder="*/10 8-18 * * 1-5" class="{{ $input }} font-mono" />
                    </div>
                @endif
                <div>
                    <label class="text-xs text-muted">Job type</label>
                    <select wire:model.live="cronType" class="{{ $input }}">
                        <option value="php">Run a PHP script</option>
                        <option value="url">Call a URL on my domain</option>
                    </select>
                </div>
                <div class="{{ $cronType === 'php' ? '' : 'md:col-span-2' }}">
                    <label class="text-xs text-muted">{{ $cronType === 'php' ? 'PHP file (relative to your home folder)' : 'URL (one of your domains)' }}</label>
                    <input type="text" wire:model="cronTarget" class="{{ $input }} font-mono"
                        placeholder="{{ $cronType === 'php' ? 'public_html/example.com/cron.php' : 'https://example.com/wp-cron.php?doing_wp_cron' }}" />
                </div>
                @if ($cronType === 'php')
                    <div>
                        <label class="text-xs text-muted">Arguments (optional)</label>
                        <input type="text" wire:model="cronArgs" placeholder="schedule:run" class="{{ $input }} font-mono" />
                    </div>
                @endif
            </div>
            <div>
                <x-button.primary class="!w-fit" type="button" wire:click="addCron" wire:loading.attr="disabled" wire:target="addCron">Add cron job</x-button.primary>
            </div>
            <p class="text-xs text-muted">
                PHP jobs run with the same restrictions as your website. URL jobs only work for your own domains — use <span class="font-mono">https://</span> once SSL is active, because redirects are not followed.
                A job that is still running is not started again, and each run is stopped after 5 minutes. The output of the last run is saved in <span class="font-mono">logs/cron-&lt;id&gt;.log</span>.
                Cron jobs used: {{ count($cronJobs) }} of {{ $cronMeta['limit'] ?? 0 }}.
            </p>
        </div>
        <div class="card overflow-hidden" style="{{ $cardStyle }}">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-muted border-b border-neutral">
                    <th class="py-2 px-4 font-medium">Schedule</th><th class="py-2 px-4 font-medium">Job</th><th class="py-2 px-4 font-medium">Status</th><th class="py-2 px-4 font-medium text-right">Actions</th>
                </tr></thead>
                <tbody>
                    @forelse ($cronJobs as $j)
                        <tr class="border-b border-neutral" wire:key="cron-{{ $j['id'] }}">
                            <td class="py-2 px-4 font-mono whitespace-nowrap">{{ $j['schedule'] }}</td>
                            <td class="py-2 px-4 font-mono break-all">
                                <span class="font-sans text-muted">{{ $j['type'] === 'php' ? 'PHP' : 'URL' }}</span>
                                {{ $j['target'] }} {{ $j['args'] ?? '' }}
                                <div class="font-sans text-xs text-muted">id {{ $j['id'] }}</div>
                            </td>
                            <td class="py-2 px-4">
                                @if ($j['enabled'] ?? true) <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-success/20 text-success">Active</span>
                                @else <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-background text-muted">Paused</span> @endif
                            </td>
                            <td class="py-2 px-4 text-right whitespace-nowrap">
                                <button type="button" class="text-primary-600 cursor-pointer mr-3"
                                    wire:click="toggleCron({{ \Illuminate\Support\Js::from($j['id']) }}, {{ ($j['enabled'] ?? true) ? 'false' : 'true' }})">{{ ($j['enabled'] ?? true) ? 'Pause' : 'Resume' }}</button>
                                <button type="button" class="text-error cursor-pointer"
                                    wire:click="deleteCron({{ \Illuminate\Support\Js::from($j['id']) }})" wire:confirm="Delete this cron job?">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-muted">No cron jobs yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endif
