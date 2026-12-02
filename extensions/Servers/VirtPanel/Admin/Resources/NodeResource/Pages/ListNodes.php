<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\NodeResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\NodeResource;

class ListNodes extends ListRecords
{
    protected static string $resource = NodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Nodes are created by the cluster "Sync nodes" action, never by hand.
        ];
    }
}
