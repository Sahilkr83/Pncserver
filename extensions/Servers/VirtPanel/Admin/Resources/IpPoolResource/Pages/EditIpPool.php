<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpPoolMigrationService;

class EditIpPool extends EditRecord
{
    protected static string $resource = IpPoolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('migrateAddresses')
                ->label('Migrate addresses')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->authorize('update')
                ->rateLimit(3)
                ->schema([
                    Select::make('destination_pool_id')
                        ->label('Destination pool')
                        ->options(fn () => IpPool::where('cluster_id', $this->record->cluster_id)
                            ->where('id', '!=', $this->record->id)
                            ->where('enabled', true)
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (IpPool $pool) => [$pool->id => $pool->name . ($pool->node ? ' (' . $pool->node->name . ')' : '')]))
                        ->required()
                        ->searchable()
                        ->helperText('All assigned addresses in this pool will be moved to the destination pool. Free addresses stay here.'),
                ])
                ->action(function (array $data) {
                    $destination = IpPool::where('cluster_id', $this->record->cluster_id)->find($data['destination_pool_id']);

                    if (!$destination) {
                        Notification::make()->title('Destination pool not found')->danger()->send();

                        return;
                    }

                    $service = new IpPoolMigrationService;

                    try {
                        $preview = $service->preview($this->record, $destination);

                        if ($preview['conflicts']->isNotEmpty()) {
                            Notification::make()
                                ->title('Cannot migrate')
                                ->body($preview['conflicts']->count() . ' address(es) already exist in the destination pool: ' . $preview['conflicts']->take(5)->implode(', ') . ($preview['conflicts']->count() > 5 ? '…' : ''))
                                ->danger()
                                ->send();

                            return;
                        }

                        $result = $service->migrate($this->record, $destination);

                        if ($result['failed'] !== []) {
                            Notification::make()
                                ->title('Partial migration')
                                ->body($result['migrated'] . ' address(es) migrated, ' . count($result['failed']) . ' failed: ' . implode('; ', array_slice($result['failed'], 0, 3)) . (count($result['failed']) > 3 ? '…' : ''))
                                ->warning()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Migration complete')
                                ->body($result['migrated'] . ' assigned address(es) moved to "' . $destination->name . '". VM cloud-init configs were updated; changes apply on next boot or reinstall.')
                                ->success()
                                ->send();
                        }
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Migration failed')->body($e->getMessage())->danger()->send();
                    }
                })
                ->requiresConfirmation()
                ->modalHeading('Migrate addresses to another pool')
                ->modalDescription('Choose the destination pool. Assigned addresses will be moved, free addresses will remain in this pool. This updates VM cloud-init configs but does not reboot or reinstall guests.')
                ->modalSubmitActionLabel('Migrate'),
            DeleteAction::make(),
        ];
    }
}
