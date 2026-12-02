<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\IpPoolResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\IpPoolResource;

class ListIpPools extends ListRecords
{
    protected static string $resource = IpPoolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
