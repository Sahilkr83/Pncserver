<?php

namespace App\Admin\Pages\Reseller;

use App\ResellerCore\Activity;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema;

class ActivityLogs extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-history-line';

    protected static ?string $title = 'Activity Logs';

    protected static ?string $slug = 'reseller/activity-logs';

    protected static ?int $navigationSort = 6;

    protected string $view = 'admin.reseller.activity-logs';

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.audit.view') ?? false)
            && Schema::hasTable('reseller_events');
    }

    public function table(Table $table): Table
    {
        abort_unless(static::canAccess(), 403);

        return $table->query(Activity::query()->with(['actor:id,email', 'application:id,reference']))
            ->columns([
                TextColumn::make('created_at')->label('Time')->dateTime()->sortable(),
                TextColumn::make('action')->searchable()->formatStateUsing(fn (string $state) => __('reseller.events.' . $state)),
                TextColumn::make('actor.email')->label('Actor')->placeholder('System or former user'),
                TextColumn::make('application.reference')->label('Application')->placeholder('Program'),
                TextColumn::make('message')->wrap()->limit(160)->placeholder('—'),
                TextColumn::make('metadata')->getStateUsing(fn (Activity $record) => $record->metadata ? json_encode($record->metadata) : null)->placeholder('—'),
            ])
            ->defaultSort('id', 'desc');
    }
}
