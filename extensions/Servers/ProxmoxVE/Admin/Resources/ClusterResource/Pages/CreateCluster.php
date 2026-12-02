<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource\Pages;

use Exception;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ClusterService;

class CreateCluster extends CreateRecord
{
    protected static string $resource = ClusterResource::class;

    /**
     * Seed ext_proxmoxve_nodes right after the cluster is saved (interface
     * contract §8) — a failed sync must never break the save itself.
     */
    protected function afterCreate(): void
    {
        self::syncNodesQuietly($this->record);
    }

    public static function syncNodesQuietly(Cluster $cluster): void
    {
        try {
            (new ClusterService($cluster))->syncNodes();
        } catch (Exception $e) {
            Notification::make()
                ->title('Node sync failed')
                ->body($e->getMessage())
                ->warning()
                ->send();
        }
    }
}
