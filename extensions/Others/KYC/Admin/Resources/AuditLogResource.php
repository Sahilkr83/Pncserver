<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\KYC\Admin\Resources\AuditLogResource\Pages\ListAuditLogs;
use Paymenter\Extensions\Others\KYC\Models\AuditLog;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC KYC';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $slug = 'kyc-audit-logs';

    public static function canViewAny(): bool
    {
        return \Paymenter\Extensions\Others\KYC\Services\KycService::staffCan(auth()->user(), 'admin.kyc.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('action')->badge()->searchable(),
            TextColumn::make('subject.email')->label('Customer')->searchable(),
            TextColumn::make('actor.email')->label('By')->searchable(),
            TextColumn::make('document_id')->label('Doc')->toggleable(),
            TextColumn::make('ip')->searchable()->toggleable(),
            TextColumn::make('meta')->state(fn ($record) => $record->meta ? json_encode($record->meta, JSON_UNESCAPED_UNICODE) : '')->limit(60)->toggleable(),
        ])->filters([
            SelectFilter::make('action')->options(fn () => AuditLog::query()->distinct()->pluck('action', 'action')->all()),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
