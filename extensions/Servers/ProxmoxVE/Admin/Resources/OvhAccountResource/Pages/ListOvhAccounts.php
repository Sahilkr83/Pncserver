<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource;

class ListOvhAccounts extends ListRecords
{
    protected static string $resource = OvhAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
