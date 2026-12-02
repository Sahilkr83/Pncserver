<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SavedReplyResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SavedReplyResource;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class ManageSavedReplies extends ManageRecords
{
    protected static string $resource = SavedReplyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()])
                ->after(fn ($record) => AuditLog::record('saved_reply.created', 'saved_reply', $record->id)),
        ];
    }
}
