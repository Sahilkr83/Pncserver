<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SlaPolicyResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SlaPolicyResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManageSlaPolicies extends ManageRecords
{
    protected static string $resource = SlaPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->after(fn ($record) => AuditLog::record('sla.created', 'sla_policy', $record->id))];
    }
}
