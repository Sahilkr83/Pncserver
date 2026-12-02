<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\DepartmentResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\DepartmentResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManageDepartments extends ManageRecords
{
    protected static string $resource = DepartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->after(fn ($record) => AuditLog::record('department.created', 'department', $record->id)),
        ];
    }
}
