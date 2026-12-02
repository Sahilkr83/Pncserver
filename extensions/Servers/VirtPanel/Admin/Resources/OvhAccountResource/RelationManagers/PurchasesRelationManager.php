<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\OvhAccountResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhPurchase;

/**
 * Read-only ledger of auto-purchase intents (pending/delivered/failed).
 * Rows are written by OvhOrderService only — failed purchases are kept on
 * purpose (money may have moved), so there are no create/edit/delete actions.
 */
class PurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'purchases';

    protected static ?string $model = OvhPurchase::class;

    protected static ?string $title = 'IP purchases';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('ip')
            ->columns([
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'delivered' => 'success',
                        'pending' => 'warning',
                        default => 'danger',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('ip')
                    ->label('IP')
                    ->copyable()
                    ->placeholder('—'),
                TextColumn::make('node.name')
                    ->label('Node')
                    ->placeholder('—'),
                TextColumn::make('order_id')
                    ->label('Order')
                    ->placeholder('—'),
                TextColumn::make('amount')
                    ->label('Amount')
                    ->state(fn (OvhPurchase $record) => $record->amount !== null
                        ? trim($record->amount . ' ' . ($record->currency ?? ''))
                        : null)
                    ->placeholder('—'),
                TextColumn::make('error')
                    ->limit(50)
                    ->tooltip(fn (OvhPurchase $record) => $record->error)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('When')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_combine(OvhPurchase::STATUSES, array_map('ucfirst', OvhPurchase::STATUSES))),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
