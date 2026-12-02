<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpRotationRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpRotationRequestResource;

class ListIpRotationRequests extends ListRecords
{
    protected static string $resource = IpRotationRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
        ];
    }
}
