<?php

namespace App\Admin\Resources;

use App\Admin\Resources\ResellerApplicationResource\Pages\ListApplications;
use App\Admin\Resources\ResellerApplicationResource\Pages\ViewApplication;
use App\ResellerCore\Application;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as DatabaseSchema;

class ResellerApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $slug = 'reseller-applications';

    protected static ?string $navigationLabel = 'Applications';

    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-file-list-3-line';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.applications.view') ?? false)
            && DatabaseSchema::hasTable('reseller_applications');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function getNavigationBadge(): ?string
    {
        return static::canViewAny() ? (string) Application::where('status', 'pending')->count() : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([View::make('admin.reseller.application-details')->columnSpanFull()]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'reviewer']))
            ->columns([
                TextColumn::make('reference')->searchable()->label('Reference'),
                TextColumn::make('user.name')->label('Customer')->searchable(['first_name', 'last_name']),
                TextColumn::make('user.email')->label('Customer email')->searchable(),
                TextColumn::make('business_name')->searchable()->placeholder('—'),
                TextColumn::make('machine_label')->searchable()->label('Machine'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => __('reseller.status.' . $state)),
                TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
                TextColumn::make('updated_at')->label('Updated')->dateTime()->sortable(),
                TextColumn::make('reviewer.email')->label('Assigned reviewer')->placeholder('Unassigned'),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(Application::STATUSES)->mapWithKeys(fn ($status) => [$status => __('reseller.status.' . $status)])->all()),
                SelectFilter::make('user_id')->label('Customer')->relationship('user', 'email')->searchable(),
                Filter::make('submitted')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListApplications::route('/'), 'view' => ViewApplication::route('/{record}')];
    }
}
