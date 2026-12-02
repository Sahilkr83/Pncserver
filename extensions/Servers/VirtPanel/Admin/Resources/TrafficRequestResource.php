<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TrafficRequestResource\Pages\ListTrafficRequests;
use Paymenter\Extensions\Servers\VirtPanel\Models\TrafficRequest;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficPlanService;

/**
 * Bandwidth requests: a customer picked a bandwidth plan. Approve adds the GB to the server
 * for every month (the same "extra bandwidth, keep every month" the Bandwidth page uses).
 */
class TrafficRequestResource extends Resource
{
    protected static ?string $model = TrafficRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-plus-circle';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Bandwidth requests';

    protected static ?string $modelLabel = 'bandwidth request';

    protected static ?string $pluralModelLabel = 'bandwidth requests';

    protected static ?string $slug = 'bandwidth-requests';

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = static::getModel()::query()->where('status', 'pending')->count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Bandwidth requests waiting for approval';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('server.hostname')->label('Server')->searchable()->sortable(),
                TextColumn::make('user.name')->label('Customer')->searchable()->sortable(),
                TextColumn::make('plan_name')->label('Plan')->searchable(),
                TextColumn::make('extra_gb')->label('Extra bandwidth')->suffix(' GB / month')->sortable(),
                TextColumn::make('price')->label('Price')->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'denied' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->sortable(),
                TextColumn::make('requested_at')->label('Requested')->since()->dateTimeTooltip()->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['server', 'user']))
            ->filters([
                SelectFilter::make('status')
                    ->options(['pending' => 'Pending', 'approved' => 'Approved', 'denied' => 'Denied'])
                    ->multiple(),
            ])
            ->defaultSort('requested_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->authorize('update')
                    ->visible(fn (TrafficRequest $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->modalHeading('Approve bandwidth request')
                    ->modalDescription(fn (TrafficRequest $record) => $record->extra_gb . ' GB is added to the monthly bandwidth of ' . ($record->server?->hostname ?? 'this server') . ' and stays every month. Make sure the customer has paid' . ($record->price ? ' (' . $record->price . ')' : '') . '.')
                    ->modalSubmitActionLabel('Approve')
                    ->action(function (TrafficRequest $record) {
                        if ((new TrafficPlanService)->approve($record)) {
                            Notification::make()->title('Approved: +' . $record->extra_gb . ' GB every month')->success()->send();
                        } else {
                            Notification::make()->title('This request is no longer pending')->warning()->send();
                        }
                    }),
                Action::make('deny')
                    ->label('Deny')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->authorize('update')
                    ->visible(fn (TrafficRequest $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('admin_notes')->label('Notes (optional)')->rows(3),
                    ])
                    ->modalHeading('Deny bandwidth request')
                    ->modalSubmitActionLabel('Deny')
                    ->action(function (TrafficRequest $record, array $data) {
                        (new TrafficPlanService)->deny($record, $data['admin_notes'] ?? null);
                        Notification::make()->title('Request denied')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrafficRequests::route('/'),
        ];
    }
}
