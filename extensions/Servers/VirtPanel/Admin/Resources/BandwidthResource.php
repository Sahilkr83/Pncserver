<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\BandwidthResource\Pages\ListBandwidth;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;

/**
 * Bandwidth: the monthly traffic of every customer server against its limit, heaviest users first.
 * Uses the existing traffic accounting (VirtPanel -> Settings -> Traffic); nothing new is measured.
 */
class BandwidthResource extends Resource
{
    protected static ?string $model = Server::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Bandwidth';

    protected static ?string $modelLabel = 'server';

    protected static ?string $pluralModelLabel = 'Bandwidth';

    protected static ?string $slug = 'bandwidth';

    /** Red badge: servers currently slowed down or suspended because of traffic. */
    public static function getNavigationBadge(): ?string
    {
        try {
            $n = Server::query()->whereIn('traffic_state', TrafficService::RESTRICTED_STATES)->count();

            return $n > 0 ? (string) $n : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Customer servers only, the biggest counted traffic first. */
    public static function getEloquentQuery(): Builder
    {
        $expr = match ((new TrafficService)->mode()) {
            'in' => 'traffic_in_bytes',
            'both' => '(traffic_in_bytes + traffic_out_bytes)',
            default => 'traffic_out_bytes',
        };

        return parent::getEloquentQuery()
            ->whereNotNull('service_id')
            ->where('status', '!=', 'orphan')
            ->with(['service.user', 'service.product.settings'])
            ->orderByRaw($expr . ' desc');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ViewColumn::make('hostname')
                    ->label('Server')
                    ->view('virtpanel::admin.bandwidth-cell')
                    ->extraHeaderAttributes(['style' => 'width:100%'])
                    ->extraCellAttributes(['style' => 'width:100%'])
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(function (Builder $q) use ($search) {
                        $q->where('hostname', 'like', '%' . $search . '%')
                            ->orWhere('vmid', 'like', '%' . $search . '%')
                            ->orWhere('node', 'like', '%' . $search . '%');
                    })),
            ])
            ->recordUrl(null)
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBandwidth::route('/'),
        ];
    }
}
