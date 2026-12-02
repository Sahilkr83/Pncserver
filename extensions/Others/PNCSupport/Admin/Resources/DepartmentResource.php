<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\DepartmentResource\Pages\ManageDepartments;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-building-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Departments';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'department';

    protected static function allowed(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.pncsupport.departments.manage');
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
        return static::allowed();
    }

    public static function canDeleteAny(): bool
    {
        return static::allowed();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(120),
            TextInput::make('slug')
                ->helperText('Leave empty to generate from the name.')
                ->maxLength(140)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn ($state, Get $get) => Str::slug($state ?: $get('name')) ?: 'dept-' . substr(md5((string) $get('name')), 0, 8)),
            Textarea::make('description')->columnSpanFull(),
            TextInput::make('email')
                ->label('Department email (optional)')
                ->email()
                ->maxLength(190),
            Select::make('default_priority_id')
                ->label('Default priority')
                ->options(fn () => Priority::orderBy('weight')->pluck('name', 'id')->all()),
            Select::make('auto_assign')
                ->label('Auto-assignment')
                ->options([
                    'none' => 'Off (manual)',
                    'round_robin' => 'Round-robin',
                    'least_busy' => 'Least busy staff member',
                ])
                ->default('none')
                ->required(),
            Select::make('staff')
                ->label('Assigned staff')
                ->multiple()
                ->preload()
                ->relationship('staff', 'id', fn (Builder $query) => $query->whereNotNull('role_id'))
                ->getOptionLabelFromRecordUsing(fn ($record) => $record->name),
            Toggle::make('is_active')->label('Available')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('staff_count')->counts('staff')->label('Staff'),
                TextColumn::make('auto_assign')->label('Auto-assign')->badge(),
                IconColumn::make('is_active')->label('Available')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('department.updated', 'department', $record->id)),
                DeleteAction::make()->after(fn ($record) => AuditLog::record('department.deleted', 'department', $record->id)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
