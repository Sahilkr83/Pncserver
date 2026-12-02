<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\PriorityResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\PriorityResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManagePriorities extends ManageRecords
{
    protected static string $resource = PriorityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->after(fn ($record) => AuditLog::record('priority.created', 'priority', $record->id)),
        ];
    }
}
