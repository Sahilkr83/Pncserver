<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources;

use Filament\Resources\Resource;
use Paymenter\Extensions\Others\KYC\Admin\Resources\SettingsResource\Pages\ManageSettings;
use Paymenter\Extensions\Others\KYC\Models\Verification;
use Paymenter\Extensions\Others\KYC\Services\KycService;

/**
 * Menu entry "PNC KYC > Settings". It has no table of its own: the only page is the settings form.
 */
class SettingsResource extends Resource
{
    protected static ?string $model = Verification::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC KYC';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $modelLabel = 'KYC settings';

    protected static ?string $slug = 'kyc-settings';

    public static function canViewAny(): bool
    {
        return KycService::staffCan(auth()->user(), 'admin.kyc.settings');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageSettings::route('/')];
    }
}
