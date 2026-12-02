<?php

namespace App\Admin\Resources;

use App\Admin\Resources\ResellerAccountResource\Pages\ListAccounts;
use App\Admin\Resources\ResellerAccountResource\Pages\ViewAccount;
use App\ResellerCore\Account;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as DatabaseSchema;

class ResellerAccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static ?string $slug = 'reseller-accounts';

    protected static ?string $navigationLabel = 'All Resellers';

    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-store-2-line';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.accounts.manage') ?? false)
            && DatabaseSchema::hasTable('resellers');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([View::make('admin.reseller.account-details')->columnSpanFull()]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'application']))
            ->columns([
                TextColumn::make('reference')->label('Reseller reference')->searchable(),
                TextColumn::make('user.email')->label('Customer')->searchable(),
                TextColumn::make('application.business_name')->label('Business name')->searchable(),
                TextColumn::make('application.reference')->label('Application')->searchable(),
                TextColumn::make('created_at')->label('Approved')->dateTime()->sortable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => __('reseller.status.' . $state)),
                TextColumn::make('funding_minor')->label('Activation requirement')->money('INR', divideBy: 100),
            ])
            ->filters([SelectFilter::make('status')->options(collect(Account::STATUSES)->mapWithKeys(fn ($status) => [$status => __('reseller.status.' . $status)])->all())])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAccounts::route('/'), 'view' => ViewAccount::route('/{record}')];
    }
}
