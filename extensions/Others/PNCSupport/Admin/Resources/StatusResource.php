<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\StatusResource\Pages\ManageStatuses;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class StatusResource extends Resource
{
    protected static ?string $model = Status::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-flow-chart';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Statuses';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'status';

    protected static function allowed(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.pncsupport.statuses.manage');
    }

    public static function canViewAny(): bool
    {
        return static::allowed();
    }

    public static function canCreate(): bool
    {
        return static::allowed();
    }

    public static function canEdit($record): bool
    {
        return static::allowed();
    }

    /**
     * System statuses and statuses that tickets still use can never be deleted.
     */
    public static function canDelete($record): bool
    {
        return static::allowed()
            && !$record->is_system
            && !DB::table('pncsupport_tickets')->where('status_id', $record->id)->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('key')
                ->required()
                ->alphaDash()
                ->maxLength(40)
                ->unique(ignoreRecord: true)
                ->disabled(fn ($record) => $record?->is_system)
                ->dehydrated(fn ($record) => !$record?->is_system),
            TextInput::make('name')->required()->maxLength(80),
            Select::make('color')
                ->options(['gray' => 'Gray', 'blue' => 'Blue', 'green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'])
                ->default('gray')
                ->required(),
            Select::make('behavior')
                ->label('Behavior')
                ->helperText('Controls how SLA timers and automation treat tickets in this status.')
                ->options(Status::BEHAVIORS)
                ->required(),
            TextInput::make('sort_order')->numeric()->default(100),
            Toggle::make('is_default')->label('Default status for new tickets'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->badge()->color(fn ($record) => match ($record->color) {
                    'blue' => 'info', 'green' => 'success', 'amber' => 'warning', 'red' => 'danger', default => 'gray',
                }),
                TextColumn::make('key')->color('gray'),
                TextColumn::make('behavior')->formatStateUsing(fn ($state) => Status::BEHAVIORS[$state] ?? $state),
                IconColumn::make('is_default')->label('Default')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('status.updated', 'status', $record->id)),
                DeleteAction::make()->after(fn ($record) => AuditLog::record('status.deleted', 'status', $record->id)),
            ])
            ->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStatuses::route('/')];
    }
}
