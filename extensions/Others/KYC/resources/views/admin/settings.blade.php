<x-filament-panels::page>
    <style>
        .pnc-kyc-settings { --pnc: #0ea5e9; }
        .pnc-kyc-settings .fi-section { border-radius: 12px; }
        .pnc-kyc-settings > form > .fi-sc > .fi-section { border-left: 3px solid var(--pnc); }
        .pnc-kyc-settings .pnc-actions { position: sticky; bottom: 0; z-index: 5; display: flex; justify-content: flex-end; gap: .75rem; padding: .85rem 0; margin-top: 1rem; background: inherit; }
        .pnc-kyc-settings .pnc-actions .fi-btn { background: var(--pnc); }
        @media (max-width: 640px) { .pnc-kyc-settings .pnc-actions .fi-btn { width: 100%; justify-content: center; } }
    </style>

    <div class="pnc-kyc-settings">
        <form wire:submit="save">
            {{ $this->form }}

            <div class="pnc-actions">
                <x-filament::button type="submit" icon="heroicon-o-check">Save settings</x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
