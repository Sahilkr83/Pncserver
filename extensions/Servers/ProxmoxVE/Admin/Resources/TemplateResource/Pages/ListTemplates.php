<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\TemplateResource\Pages;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\TemplateResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Template;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProxmoxApiClient;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discoverTemplates')
                ->label('Discover templates')
                ->icon('heroicon-o-magnifying-glass')
                ->rateLimit(3)
                ->authorize('create')
                ->schema([
                    Select::make('cluster_id')
                        ->label('Cluster')
                        ->options(fn () => Cluster::where('active', true)->orderBy('name')->pluck('name', 'id'))
                        ->required(),
                ])
                ->action(function (array $data) {
                    $cluster = Cluster::find($data['cluster_id']);

                    if (!$cluster) {
                        Notification::make()->title('Cluster not found')->danger()->send();

                        return;
                    }

                    try {
                        $vms = (new ProxmoxApiClient($cluster))->clusterResources('vm');
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Discovery failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    $created = 0;
                    $skipped = 0;

                    foreach ($vms as $vm) {
                        // PVE marks template VMs with template=1 in the resource inventory
                        if ((int) ($vm['template'] ?? 0) !== 1) {
                            continue;
                        }

                        $exists = Template::where('cluster_id', $cluster->id)
                            ->where('vmid', (int) $vm['vmid'])
                            ->exists();

                        if ($exists) {
                            $skipped++;

                            continue;
                        }

                        Template::create([
                            'cluster_id' => $cluster->id,
                            'node' => (string) ($vm['node'] ?? ''),
                            'vmid' => (int) $vm['vmid'],
                            'name' => (string) ($vm['name'] ?? ('Template ' . $vm['vmid'])),
                            'min_disk_gb' => max(1, (int) ceil(((int) ($vm['maxdisk'] ?? 0)) / 1073741824)) ?: 8,
                            'enabled' => true,
                        ]);

                        $created++;
                    }

                    Notification::make()
                        ->title('Template discovery finished')
                        ->body($created . ' added, ' . $skipped . ' already existed. Review cloud-init flags before selling them.')
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
