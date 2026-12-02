<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\TagResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\TagResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManageTags extends ManageRecords
{
    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->after(fn ($record) => AuditLog::record('tag.created', 'tag', $record->id))];
    }
}
