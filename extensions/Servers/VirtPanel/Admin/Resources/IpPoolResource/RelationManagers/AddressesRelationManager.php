<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\RelationManagers;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Services\MacService;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class AddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    protected static ?string $model = IpAddress::class;

    protected static ?string $title = 'IP Addresses';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('address')
            ->columns([
                TextColumn::make('address')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('gateway')
                    ->placeholder(fn (IpAddress $record) => $record->pool?->gateway ? 'Pool: ' . $record->pool->gateway : '—'),
                TextColumn::make('mac')
                    ->label('MAC')
                    ->copyable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('rdns')
                    ->label('Reverse DNS')
                    ->copyable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('ovh_managed')
                    ->label('OVH')
                    ->badge()
                    ->state(fn (IpAddress $record) => $record->ovh_managed ? 'OVH' : null)
                    ->color('info')
                    ->placeholder('—'),
                TextColumn::make('state')
                    ->label('State')
                    ->badge()
                    ->state(fn (IpAddress $record) => $record->reserved ? 'reserved' : ($record->assigned_server_id ? 'assigned' : 'free'))
                    ->color(fn (string $state) => match ($state) {
                        'free' => 'success',
                        'reserved' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('server.hostname')
                    ->label('Server')
                    ->placeholder('—')
                    ->url(fn (IpAddress $record) => $record->assigned_server_id
                        ? ServerResource::getUrl('view', ['record' => $record->assigned_server_id])
                        : null),
                TextColumn::make('note')
                    ->limit(30)
                    ->tooltip(fn (IpAddress $record) => $record->note)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->options([
                        'free' => 'Free',
                        'assigned' => 'Assigned',
                        'reserved' => 'Reserved',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'free' => $query->whereNull('assigned_server_id')->where('reserved', false),
                        'assigned' => $query->whereNotNull('assigned_server_id'),
                        'reserved' => $query->where('reserved', true),
                        default => $query,
                    }),
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema([
                        TextInput::make('address')
                            ->required()
                            ->rules([
                                'ip',
                                fn () => Rule::unique('ext_virtpanel_ip_addresses', 'address')->where('ip_pool_id', $this->ownerRecord->id),
                                function () {
                                    return function (string $attribute, mixed $value, \Closure $fail) {
                                        if (!$this->ownerRecord->contains($value)) {
                                            $fail('The address must belong to this pool\'s subnet (' . ($this->ownerRecord->subnet() ?? 'unknown') . ').');
                                        }
                                    };
                                },
                            ])
                            ->helperText('Bare IP, no CIDR suffix. Must be inside the pool subnet.'),
                        TextInput::make('gateway')
                            ->rules(['nullable', 'ip'])
                            ->helperText('Overrides the pool gateway when set'),
                        TextInput::make('mac')
                            ->rules(IpAddress::macRule())
                            ->placeholder('02:00:00:aa:bb:cc')
                            ->helperText('Optional virtual MAC — injected into net0 during provisioning'),
                        Toggle::make('reserved')
                            ->helperText('Reserved addresses are never auto-allocated'),
                        TextInput::make('note')->maxLength(255),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['mac'] = IpAddress::normalizeMac($data['mac'] ?? null);

                        return $data;
                    }),
                Action::make('addRange')
                    ->label('Add range')
                    ->icon('heroicon-o-plus-circle')
                    ->rateLimit(3)
                    ->authorize('create')
                    ->schema([
                        TextInput::make('start')
                            ->label('First address')
                            ->required()
                            ->rules(['ip'])
                            ->placeholder('203.0.113.10'),
                        TextInput::make('end')
                            ->label('Last address')
                            ->required()
                            ->rules(['ip'])
                            ->placeholder('203.0.113.250'),
                    ])
                    ->action(function (array $data) {
                        try {
                            $addresses = $this->expandRange($data['start'], $data['end']);
                        } catch (Exception $e) {
                            Notification::make()->title('Invalid range')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        $invalid = collect($addresses)->reject(fn (string $address) => $this->ownerRecord->contains($address));

                        if ($invalid->isNotEmpty()) {
                            Notification::make()
                                ->title('Range outside pool subnet')
                                ->body($invalid->count() . ' address(es) do not belong to ' . ($this->ownerRecord->subnet() ?? 'the pool subnet') . ': ' . $invalid->take(5)->implode(', ') . ($invalid->count() > 5 ? '…' : ''))
                                ->danger()
                                ->send();

                            return;
                        }

                        $existing = IpAddress::where('ip_pool_id', $this->ownerRecord->id)
                            ->whereIn('address', $addresses)
                            ->pluck('address')
                            ->all();

                        $now = now();
                        $rows = collect($addresses)
                            ->reject(fn (string $address) => in_array($address, $existing, true))
                            ->map(fn (string $address) => [
                                'ip_pool_id' => $this->ownerRecord->id,
                                'address' => $address,
                                'reserved' => false,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ])
                            ->values()
                            ->all();

                        foreach (array_chunk($rows, 500) as $chunk) {
                            IpAddress::insert($chunk);
                        }

                        // insert() skips model events: give the new IPs their MACs now.
                        MacService::fillMissing(IpAddress::where('ip_pool_id', $this->ownerRecord->id));

                        Notification::make()
                            ->title('Range added')
                            ->body(count($rows) . ' address(es) added, ' . count($existing) . ' already existed.')
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->schema([
                        TextInput::make('address')
                            ->required()
                            ->rules([
                                'ip',
                                fn (IpAddress $record) => Rule::unique('ext_virtpanel_ip_addresses', 'address')
                                    ->where('ip_pool_id', $this->ownerRecord->id)
                                    ->ignore($record->id),
                                function () {
                                    return function (string $attribute, mixed $value, \Closure $fail) {
                                        if (!$this->ownerRecord->contains($value)) {
                                            $fail('The address must belong to this pool\'s subnet (' . ($this->ownerRecord->subnet() ?? 'unknown') . ').');
                                        }
                                    };
                                },
                            ])
                            ->disabled(fn (IpAddress $record) => $record->assigned_server_id !== null),
                        TextInput::make('gateway')->rules(['nullable', 'ip']),
                        TextInput::make('mac')
                            ->rules(IpAddress::macRule())
                            ->placeholder('02:00:00:aa:bb:cc'),
                        Toggle::make('reserved'),
                        TextInput::make('note')->maxLength(255),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['mac'] = IpAddress::normalizeMac($data['mac'] ?? null);

                        return $data;
                    }),
                Action::make('assign')
                    ->label('Assign')
                    ->icon('heroicon-o-link')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->visible(fn (IpAddress $record) => $record->assigned_server_id === null)
                    ->schema([
                        Select::make('server_id')
                            ->label('Managed server')
                            ->options(fn () => Server::where('cluster_id', $this->ownerRecord->cluster_id)
                                ->orderBy('hostname')
                                ->get()
                                ->mapWithKeys(fn (Server $server) => [$server->id => $server->hostname . ' (VMID ' . $server->vmid . ')']))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data, IpAddress $record) {
                        $server = Server::where('cluster_id', $this->ownerRecord->cluster_id)->find($data['server_id']);

                        if (!$server) {
                            Notification::make()->title('Server not found on this cluster')->danger()->send();

                            return;
                        }

                        $server->assignAddress($record);

                        Notification::make()
                            ->title('Address assigned')
                            ->body($record->address . ' is now attached to ' . $server->hostname . '. Apply it inside the guest via cloud-init (reinstall) or manual configuration.')
                            ->success()
                            ->send();
                    }),
                Action::make('unassign')
                    ->label('Unassign')
                    ->icon('heroicon-o-x-mark')
                    ->color('warning')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (IpAddress $record) => $record->assigned_server_id !== null)
                    ->action(function (IpAddress $record) {
                        $record->server?->unassignAddress($record);

                        Notification::make()->title($record->address . ' released back to the pool')->success()->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (IpAddress $record) => $record->assigned_server_id === null),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('delete')
                        ->label('Delete selected')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->authorize('deleteAny')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $free = $records->filter(fn (IpAddress $record) => $record->assigned_server_id === null);
                            $skipped = $records->count() - $free->count();

                            $free->each->delete();

                            Notification::make()
                                ->title($free->count() . ' address(es) deleted' . ($skipped > 0 ? ', ' . $skipped . ' assigned skipped' : ''))
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('setMac')
                        ->label('Set MAC')
                        ->icon('heroicon-o-signal')
                        ->authorize('updateAny')
                        ->schema([
                            TextInput::make('mac')
                                ->label('Virtual MAC')
                                ->rules(IpAddress::macRule())
                                ->placeholder('02:00:00:aa:bb:cc')
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $mac = IpAddress::normalizeMac($data['mac']);
                            $records->each->update(['mac' => $mac]);

                            Notification::make()->title($records->count() . ' address(es) updated')->success()->send();
                        })
                        ->modalHeading('Set MAC on selected addresses')
                        ->modalSubmitActionLabel('Set MAC')
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('clearMac')
                        ->label('Clear MAC')
                        ->icon('heroicon-o-x-mark')
                        ->color('warning')
                        ->authorize('updateAny')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $records->each->update(['mac' => null]);

                            Notification::make()->title($records->count() . ' address(es) cleared')->success()->send();
                        })
                        ->modalHeading('Clear MAC addresses')
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reserve')
                        ->label('Reserve')
                        ->icon('heroicon-o-lock-closed')
                        ->authorize('updateAny')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $updated = $records->where('assigned_server_id', null)->each->update(['reserved' => true])->count();
                            $skipped = $records->count() - $updated;

                            Notification::make()->title($updated . ' address(es) reserved' . ($skipped > 0 ? ', ' . $skipped . ' assigned skipped' : ''))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('unreserve')
                        ->label('Unreserve')
                        ->icon('heroicon-o-lock-open')
                        ->authorize('updateAny')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $records->each->update(['reserved' => false]);

                            Notification::make()->title($records->count() . ' address(es) unreserved')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('address');
    }

    /**
     * Expand a start/end pair into every address between them (inclusive).
     * Supports IPv4 and IPv6, capped at 1024 addresses per batch.
     *
     * @return array<int, string>
     *
     * @throws Exception
     */
    private function expandRange(string $start, string $end): array
    {
        $start = trim($start);
        $end = trim($end);

        if (filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($end, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $from = ip2long($start);
            $to = ip2long($end);

            if ($to < $from) {
                throw new Exception('The last address must be greater than or equal to the first');
            }

            if ($to - $from + 1 > 1024) {
                throw new Exception('Range too large — 1024 addresses at most per batch');
            }

            $ips = [];
            for ($long = $from; $long <= $to; $long++) {
                $ips[] = long2ip($long);
            }

            return $ips;
        }

        if (filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && filter_var($end, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $from = inet_pton($start);
            $to = inet_pton($end);

            if ($to < $from) {
                throw new Exception('The last address must be greater than or equal to the first');
            }

            $ips = [];
            $current = $from;

            while ($current <= $to) {
                $ips[] = inet_ntop($current);

                if (count($ips) > 1024) {
                    throw new Exception('Range too large — 1024 addresses at most per batch');
                }

                $current = $this->incrementIpv6($current);
            }

            return $ips;
        }

        throw new Exception('First and last address must be valid IPs of the same family (both IPv4 or both IPv6)');
    }

    /**
     * Increment a 16-byte packed IPv6 address by one (network byte order).
     */
    private function incrementIpv6(string $binary): string
    {
        for ($i = strlen($binary) - 1; $i >= 0; $i--) {
            $byte = ord($binary[$i]);

            if ($byte < 255) {
                $binary[$i] = chr($byte + 1);

                return $binary;
            }

            $binary[$i] = "\0";
        }

        return $binary; // wrapped past ffff::ffff — the range cap guards the caller
    }
}
