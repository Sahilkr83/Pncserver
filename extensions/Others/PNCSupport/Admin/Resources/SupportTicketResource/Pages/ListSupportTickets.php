<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource;
use Paymenter\Extensions\Others\PNCSupport\Admin\Widgets\SupportOverview;

class ListSupportTickets extends ListRecords
{
    protected static string $resource = SupportTicketResource::class;

    protected function getHeaderWidgets(): array
    {
        return [SupportOverview::class];
    }
}
