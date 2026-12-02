<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\NodeResource\Pages;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\NodeResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Services\ClusterService;
use Paymenter\Extensions\Servers\VirtPanel\Services\OvhIpSyncService;

class EditNode extends EditRecord
{
    protected static string $resource = NodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncFromOvh')
                ->label('Sync from OVH')
                ->icon('heroicon-o-cloud-arrow-down')
                ->rateLimit(3)
                ->authorize('update')
                ->visible(fn (Node $record) => $record->hasOvh())
                ->requiresConfirmation()
                ->modalDescription('Reads the failover IPs and vMACs routed to this OVH server and imports the ones missing locally into this node\'s bound IP pool. Existing local addresses are never modified or deleted.')
                ->action(function (Node $record) {
                    try {
                        $report = (new OvhIpSyncService)->sync($record);
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('OVH sync failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    $details = 'Remote: ' . count($report['remote']) . ' failover IP(s) — already in local pools: '
                        . $report['already_local'] . ', imported: ' . $report['imported']
                        . ($report['pool'] !== null ? ' into "' . $report['pool'] . '"' : '') . '.';

                    if ($report['missing'] > 0 && $report['pool'] === null) {
                        Notification::make()
                            ->title('OVH sync: no single node-bound pool')
                            ->body($details . ' To import the ' . $report['missing'] . ' missing IP(s), create exactly one IP pool restricted to node "' . $record->name . '" (IP Pools → edit pool → Node) and run the sync again.')
                            ->warning()
                            ->persistent()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('OVH sync complete')
                        ->body($details)
                        ->success()
                        ->send();
                }),
            Action::make('syncNodes')
                ->label('Sync nodes')
                ->icon('heroicon-o-arrow-path')
                ->rateLimit(5)
                ->authorize('update')
                ->action(function (Node $record) {
                    try {
                        (new ClusterService($record->cluster))->syncNodes();

                        Notification::make()
                            ->title('Nodes synchronized')
                            ->body('Node inventory for cluster "' . $record->cluster->name . '" refreshed.')
                            ->success()
                            ->send();
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Node sync failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }

                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $record]));
                }),
            DeleteAction::make(),
        ];
    }
}
