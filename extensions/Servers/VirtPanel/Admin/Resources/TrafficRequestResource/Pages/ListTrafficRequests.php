<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TrafficRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TrafficRequestResource;

class ListTrafficRequests extends ListRecords
{
    protected static string $resource = TrafficRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
