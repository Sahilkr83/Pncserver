<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource\Pages;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ClusterService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProxmoxApiClient;

class EditCluster extends EditRecord
{
    protected static string $resource = ClusterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Test connection')
                ->icon('heroicon-o-signal')
                ->rateLimit(5)
                ->action(function (Cluster $record) {
                    try {
                        $version = (new ProxmoxApiClient($record))->version();

                        Notification::make()
                            ->title('Connected to ' . $record->name)
                            ->body('Proxmox VE ' . ($version['version'] ?? 'unknown') . ' (release ' . ($version['release'] ?? '?') . ')')
                            ->success()
                            ->send();
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Connection to ' . $record->name . ' failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('syncNodes')
                ->label('Sync nodes')
                ->icon('heroicon-o-arrow-path')
                ->rateLimit(5)
                ->authorize('update')
                ->action(function (Cluster $record) {
                    try {
                        (new ClusterService($record))->syncNodes();

                        Notification::make()
                            ->title('Nodes synchronized')
                            ->body($record->nodes()->count() . ' node(s) on record for ' . $record->name . '.')
                            ->success()
                            ->send();
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Node sync failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            DeleteAction::make(),
        ];
    }

    /**
     * Re-sync the node inventory after every save (interface contract §8).
     */
    protected function afterSave(): void
    {
        CreateCluster::syncNodesQuietly($this->record);
    }
}
