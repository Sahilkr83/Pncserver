<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\IpRotationRequestResource\Pages\ListIpRotationRequests;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpAddress;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpPool;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpRotationRequest;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\IpRotationService;

class IpRotationRequestResource extends Resource
{
    protected static ?string $model = IpRotationRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Requests';

    protected static ?string $modelLabel = 'IP rotation request';

    protected static ?string $pluralModelLabel = 'IP rotation requests';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('server.hostname')
                    ->label('Server')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('old_ip')
                    ->label('Current IP')
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('new_ip')
                    ->label('New IP')
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('pool.name')
                    ->label('Pool')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'denied', 'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->sortable(),
                TextColumn::make('requested_at')
                    ->label('Requested')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['server', 'user', 'ipAddress', 'newIpAddress', 'pool']))
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'denied' => 'Denied',
                        'cancelled' => 'Cancelled',
                    ])
                    ->multiple(),
            ])
            ->defaultSort('requested_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->authorize('update')
                    ->visible(fn (IpRotationRequest $record) => $record->isPending())
                    ->schema([
                        Select::make('pool_id')
                            ->label('Source pool')
                            ->options(fn (IpRotationRequest $record) => IpPool::where('cluster_id', $record->server->cluster_id)
                                ->where('enabled', true)
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (IpPool $pool) => [
                                    $pool->id => $pool->name . ' (' . $pool->freeAddressesCount() . ' free)',
                                ]))
                            ->required()
                            ->searchable()
                            ->live()
                            ->helperText('The pool from which replacement IPs will be allocated.'),
                        Select::make('new_ip_address_id')
                            ->label('Replacement IP')
                            ->options(fn (IpRotationRequest $record, array $data) => empty($data['pool_id'])
                                ? []
                                : IpAddress::where('ip_pool_id', $data['pool_id'])
                                    ->whereNull('assigned_server_id')
                                    ->where('reserved', false)
                                    ->orderBy('address')
                                    ->pluck('address', 'id'))
                            ->required()
                            ->searchable()
                            ->helperText('Pick a free IP from the selected pool.'),
                    ])
                    ->action(function (IpRotationRequest $record, array $data) {
                        $pool = IpPool::find($data['pool_id']);
                        if (!$pool) {
                            Notification::make()->title('Pool not found')->danger()->send();

                            return;
                        }

                        $result = (new IpRotationService)->approve(collect([$record]), $pool, [$record->id => $data['new_ip_address_id']]);

                        if ($result['errors'] !== []) {
                            Notification::make()
                                ->title('Approval failed')
                                ->body(implode('; ', array_slice($result['errors'], 0, 3)))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()->title('Rotation approved')->body($record->old_ip . ' is now ' . $record->fresh()?->new_ip)->success()->send();
                    })
                    ->modalHeading('Approve IP rotation')
                    ->modalSubmitActionLabel('Approve'),
                Action::make('deny')
                    ->label('Deny')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->authorize('update')
                    ->visible(fn (IpRotationRequest $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('admin_notes')
                            ->label('Notes (optional)')
                            ->rows(3),
                    ])
                    ->action(function (IpRotationRequest $record, array $data) {
                        (new IpRotationService)->deny(collect([$record]), $data['admin_notes'] ?? null);
                        Notification::make()->title('Rotation denied')->success()->send();
                    })
                    ->modalHeading('Deny IP rotation')
                    ->modalSubmitActionLabel('Deny'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkApprove')
                        ->label('Approve selected')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->authorize('update')
                        ->schema(fn (Collection $records) => [
                            Select::make('pool_id')
                                ->label('Source pool')
                                ->options(fn () => IpPool::where('enabled', true)->orderBy('name')->get()->mapWithKeys(fn (IpPool $pool) => [$pool->id => $pool->name . ' (' . $pool->freeAddressesCount() . ' free)']))
                                ->required()
                                ->searchable()
                                ->live()
                                ->helperText('Only pools with at least as many free IPs as selected requests are shown.'),
                            Section::make('Replacement IPs')
                                ->description('Choose a free address from the selected pool for each requested IP.')
                                ->schema(function () use ($records) {
                                    $pending = $records->filter(fn (IpRotationRequest $r) => $r->isPending())->values();
                                    if ($pending->isEmpty()) {
                                        return [];
                                    }

                                    $components = [];
                                    foreach ($pending as $request) {
                                        $components[] = Select::make("replacement_{$request->id}")
                                            ->label($request->old_ip . ' →')
                                            ->options(fn (Get $get) => empty($get('pool_id'))
                                                ? []
                                                : IpAddress::where('ip_pool_id', $get('pool_id'))
                                                    ->whereNull('assigned_server_id')
                                                    ->where('reserved', false)
                                                    ->orderBy('address')
                                                    ->pluck('address', 'id'))
                                            ->required()
                                            ->searchable()
                                            ->helperText('Must be a free IP in the selected pool.');
                                    }

                                    return $components;
                                }),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $pending = $records->filter(fn (IpRotationRequest $r) => $r->isPending());
                            if ($pending->isEmpty()) {
                                Notification::make()->title('No pending requests selected')->warning()->send();

                                return;
                            }

                            $firstServerCluster = $pending->first()?->server?->cluster_id;
                            if ($pending->contains(fn (IpRotationRequest $r) => $r->server?->cluster_id !== $firstServerCluster)) {
                                Notification::make()->title('Bulk approval requires all requests to be on the same cluster')->danger()->send();

                                return;
                            }

                            $pool = IpPool::find($data['pool_id']);
                            if (!$pool || $pool->cluster_id !== $firstServerCluster) {
                                Notification::make()->title('Selected pool does not belong to the same cluster')->danger()->send();

                                return;
                            }

                            $replacements = [];
                            $chosenIds = [];
                            foreach ($pending as $request) {
                                $key = "replacement_{$request->id}";
                                $newIpId = (int) ($data[$key] ?? 0);
                                if ($newIpId <= 0) {
                                    Notification::make()->title('Missing replacement IP')->body('No replacement chosen for ' . $request->old_ip)->danger()->send();

                                    return;
                                }
                                if (in_array($newIpId, $chosenIds, true)) {
                                    Notification::make()->title('Duplicate replacement IP')->body('The same replacement IP was selected more than once.')->danger()->send();

                                    return;
                                }
                                $chosenIds[] = $newIpId;
                                $replacements[$request->id] = $newIpId;
                            }

                            $freeCount = IpAddress::where('ip_pool_id', $pool->id)
                                ->whereNull('assigned_server_id')
                                ->where('reserved', false)
                                ->count();

                            if ($freeCount < count($replacements)) {
                                Notification::make()->title('Not enough free IPs')->body($freeCount . ' free, ' . count($replacements) . ' needed')->danger()->send();

                                return;
                            }

                            $result = (new IpRotationService)->approve($pending, $pool, $replacements);

                            if ($result['errors'] !== []) {
                                Notification::make()
                                    ->title('Partial approval')
                                    ->body($result['updated'] . ' approved, errors: ' . implode('; ', array_slice($result['errors'], 0, 3)))
                                    ->warning()
                                    ->send();

                                return;
                            }

                            Notification::make()->title($result['updated'] . ' rotation(s) approved')->success()->send();
                        })
                        ->modalHeading('Approve selected rotations')
                        ->modalSubmitActionLabel('Approve all'),
                    BulkAction::make('bulkDeny')
                        ->label('Deny selected')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->authorize('update')
                        ->requiresConfirmation()
                        ->schema([
                            Textarea::make('admin_notes')
                                ->label('Notes (optional)')
                                ->rows(3),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $pending = $records->filter(fn (IpRotationRequest $r) => $r->isPending());
                            $count = (new IpRotationService)->deny($pending, $data['admin_notes'] ?? null);
                            Notification::make()->title($count . ' rotation(s) denied')->success()->send();
                        })
                        ->modalHeading('Deny selected rotations')
                        ->modalSubmitActionLabel('Deny all'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIpRotationRequests::route('/'),
        ];
    }
}
