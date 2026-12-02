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
use Paymenter\Extensions\Others\PNCSupport\Admin\Concerns\GuardedByPermission;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\TagResource\Pages\ManageTags;
use Paymenter\Extensions\Others\PNCSupport\Models\Tag;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;

class TagResource extends Resource
{
    use GuardedByPermission;

    protected static ?string $model = Tag::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-price-tag-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Tags';

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'tag';

    protected static function permission(): string
    {
        return 'admin.pncsupport.tags.manage';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(60)->unique(ignoreRecord: true),
            Select::make('color')
                ->options(['gray' => 'Gray', 'blue' => 'Blue', 'green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'])
                ->default('gray')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->badge()->searchable()->color(fn ($record) => match ($record->color) {
                    'blue' => 'info', 'green' => 'success', 'amber' => 'warning', 'red' => 'danger', default => 'gray',
                }),
                TextColumn::make('tickets')->label('Tickets')->state(fn ($record) => DB::table('pncsupport_ticket_tag')->where('tag_id', $record->id)->count()),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('tag.updated', 'tag', $record->id)),
                DeleteAction::make()
                    ->before(fn ($record) => DB::table('pncsupport_ticket_tag')->where('tag_id', $record->id)->delete())
                    ->after(fn ($record) => AuditLog::record('tag.deleted', 'tag', $record->id)),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return ['index' => ManageTags::route('/')];
    }
}
