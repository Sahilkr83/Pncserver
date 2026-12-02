<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources\AuditLogResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\KYC\Admin\Resources\AuditLogResource;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;
}
