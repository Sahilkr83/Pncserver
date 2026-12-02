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
use Paymenter\Extensions\Others\PNCSupport\Admin\Concerns\GuardedByPermission;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SlaPolicyResource\Pages\ManageSlaPolicies;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\SlaPolicy;
use Paymenter\Extensions\Others\PNCSupport\Services\Analytics;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class SlaPolicyResource extends Resource
{
    use GuardedByPermission;

    protected static ?string $model = SlaPolicy::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-timer-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'SLA Policies';

    protected static ?int $navigationSort = 70;

    protected static ?string $modelLabel = 'SLA policy';

    protected static function permission(): string
    {
        return 'admin.pncsupport.sla.manage';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120),
            Select::make('priority_id')->label('Priority')->placeholder('Any priority')
                ->options(fn () => Priority::orderBy('weight')->pluck('name', 'id')->all()),
            Select::make('department_id')->label('Department')->placeholder('Any department')
                ->options(fn () => Department::orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('first_response_minutes')->label('First response within (minutes)')->numeric()->minValue(1)
                ->helperText('Leave empty for no first-response deadline.'),
            TextInput::make('resolution_minutes')->label('Resolution within (minutes)')->numeric()->minValue(1),
            TextInput::make('escalate_after_minutes')->label('Escalate after being overdue for (minutes)')->numeric()->minValue(1)
                ->helperText('Raises the priority one level and alerts managers. Empty = never escalate.'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('priority.name')->placeholder('Any')->badge(),
                TextColumn::make('department.name')->placeholder('Any')->badge(),
                TextColumn::make('first_response_minutes')->label('First response')->formatStateUsing(fn ($state) => Analytics::human($state)),
                TextColumn::make('resolution_minutes')->label('Resolution')->formatStateUsing(fn ($state) => Analytics::human($state)),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('sla.updated', 'sla_policy', $record->id)),
                DeleteAction::make()->after(fn ($record) => AuditLog::record('sla.deleted', 'sla_policy', $record->id)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSlaPolicies::route('/')];
    }
}
