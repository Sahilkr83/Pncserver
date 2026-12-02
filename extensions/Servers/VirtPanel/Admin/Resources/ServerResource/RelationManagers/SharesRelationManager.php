<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Servers\VirtPanel\Models\Share;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;

/**
 * Who the customer shared this VPS with, and what they may do. An admin can
 * remove access here (the customer manages it on their own Access page).
 */
class SharesRelationManager extends RelationManager
{
    protected static string $relationship = 'shares';

    protected static ?string $model = Share::class;

    protected static ?string $title = 'Shared access';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('user.name')->label('User')->placeholder('— (not accepted yet)'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (Share $record) => $record->isActive() ? 'success' : ($record->isExpired() ? 'danger' : 'warning'))
                    ->formatStateUsing(fn (string $state, Share $record) => $record->isExpired() ? 'Expired' : ($state === 'active' ? 'Active' : 'Invited')),
                TextColumn::make('permissions')
                    ->label('Can')
                    ->formatStateUsing(fn ($state) => collect((array) $state)->map(fn ($key) => ShareService::PERMISSIONS[$key][0] ?? $key)->implode(', '))
                    ->wrap(),
                TextColumn::make('accepted_at')->label('Accepted')->since()->placeholder('—'),
                TextColumn::make('created_at')->label('Invited')->since()->sortable(),
            ])
            ->recordActions([
                DeleteAction::make()->label('Remove access')->modalHeading('Remove this access?'),
            ])
            ->defaultSort('id', 'desc');
    }
}
