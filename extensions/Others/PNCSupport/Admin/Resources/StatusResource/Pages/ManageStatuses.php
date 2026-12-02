<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\StatusResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\StatusResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManageStatuses extends ManageRecords
{
    protected static string $resource = StatusResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->after(fn ($record) => AuditLog::record('status.created', 'status', $record->id)),
        ];
    }
}
