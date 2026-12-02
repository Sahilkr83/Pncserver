<x-filament-panels::page>
    @if (! $this->ready)
        <div class="fi-section p-6">
            The PNC Support tables do not exist yet. Disable and re-enable the extension, or run
            <code>php artisan migrate --path=extensions/Others/PNCSupport/database/migrations --force</code>.
        </div>
    @else
        <div class="fi-section p-6 space-y-2">
            <p><strong>Native tickets:</strong> {{ $this->stats['native'] }}</p>
            <p><strong>Already imported:</strong> {{ $this->stats['imported'] }}</p>
            <p><strong>Waiting to import:</strong> {{ $this->stats['pending'] }}</p>
            <p class="text-sm opacity-70">
                Import copies metadata only. Native tickets, messages and attachments are never modified or deleted.
            </p>
        </div>
    @endif
</x-filament-panels::page>
