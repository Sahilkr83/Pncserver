<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\RatingResource\Pages\ListRatings;
use Paymenter\Extensions\Others\PNCSupport\Models\Rating;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;

/**
 * Customer feedback, read-only. Visible with the "view analytics" permission.
 */
class RatingResource extends Resource
{
    protected static ?string $model = Rating::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-star-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Customer Feedback';

    protected static ?int $navigationSort = 80;

    protected static ?string $modelLabel = 'rating';

    public static function canViewAny(): bool
    {
        return Access::can(auth()->user(), 'analytics.view');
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
        return $table
            ->columns([
                TextColumn::make('ticket_id')->label('Ticket')->prefix('#')->sortable(),
                TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state) . str_repeat('☆', 5 - (int) $state))->sortable(),
                TextColumn::make('feedback')->wrap()->limit(160)->placeholder('—'),
                TextColumn::make('user.name')->label('Customer')->state(fn ($record) => $record->user?->name),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListRatings::route('/')];
    }
}
