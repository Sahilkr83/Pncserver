<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ClusterResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ClusterResource;

class ListClusters extends ListRecords
{
    protected static string $resource = ClusterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
