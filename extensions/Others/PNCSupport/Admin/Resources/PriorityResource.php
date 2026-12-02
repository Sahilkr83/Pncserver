<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\PriorityResource\Pages\ManagePriorities;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class PriorityResource extends Resource
{
    protected static ?string $model = Priority::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-flag-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Priorities';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'priority';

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

    public static function canDelete($record): bool
    {
        return static::allowed()
            && !$record->is_system
            && !DB::table('pncsupport_tickets')->where('priority_id', $record->id)->exists();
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
            TextInput::make('weight')
                ->numeric()
                ->default(10)
                ->helperText('Higher = more urgent. Used for sorting.'),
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
                TextColumn::make('weight')->sortable(),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('priority.updated', 'priority', $record->id)),
                DeleteAction::make()->after(fn ($record) => AuditLog::record('priority.deleted', 'priority', $record->id)),
            ])
            ->defaultSort('weight');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePriorities::route('/')];
    }
}
