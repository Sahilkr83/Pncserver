<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TemplateResource\Pages\CreateTemplate;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TemplateResource\Pages\EditTemplate;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\TemplateResource\Pages\ListTemplates;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;

class TemplateResource extends Resource
{
    protected static ?string $model = Template::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Template')
                    ->columns(2)
                    ->schema([
                        Select::make('cluster_id')
                            ->relationship('cluster', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->disabledOn('edit'),
                        Select::make('node')
                            ->label('Node')
                            ->options(fn (Get $get) => $get('cluster_id')
                                ? Node::where('cluster_id', $get('cluster_id'))->orderBy('name')->pluck('name', 'name')
                                : [])
                            ->required()
                            ->helperText('Node the template VM lives on — run a node sync when the list is empty'),
                        TextInput::make('vmid')
                            ->label('VMID')
                            ->numeric()
                            ->required()
                            ->minValue(100)
                            ->helperText('The template VM\'s ID on the cluster'),
                        TextInput::make('name')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('Debian 13 Cloud'),
                        TextInput::make('min_disk_gb')
                            ->label('Minimum disk')
                            ->numeric()
                            ->default(8)
                            ->required()
                            ->minValue(1)
                            ->suffix('GiB')
                            ->helperText('Smallest disk this template can be cloned onto'),
                        TextInput::make('sort_order')
                            ->label('Sort order')
                            ->numeric()
                            ->default(0)
                            ->minValue(0),
                        TextInput::make('icon')
                            ->label('Icon URL')
                            ->maxLength(255)
                            ->rules(['nullable', 'url:http,https'])
                            ->placeholder('https://example.com/icons/debian.svg')
                            ->helperText('Optional http(s) image URL shown on the client reinstall page — anything else falls back to a generic icon'),
                        Toggle::make('cloudinit')
                            ->label('Cloud-init')
                            ->default(true)
                            ->helperText('Template carries a cloud-init drive — required for automatic IP/password setup'),
                        Toggle::make('enabled')
                            ->label('Enabled')
                            ->default(true),
                        Textarea::make('description')
                            ->columnSpanFull()
                            ->rows(3)
                            ->maxLength(2000),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('cluster.name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('node')
                    ->sortable(),
                TextColumn::make('vmid')
                    ->label('VMID')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('min_disk_gb')
                    ->label('Min. disk')
                    ->suffix(' GiB')
                    ->sortable(),
                IconColumn::make('cloudinit')
                    ->label('Cloud-init')
                    ->boolean(),
                IconColumn::make('enabled')
                    ->boolean(),
                TextColumn::make('sort_order')
                    ->label('Sort')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('servers_count')
                    ->counts('servers')
                    ->label('VMs')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('cluster')
                    ->relationship('cluster', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('enabled')
                    ->options([
                        '1' => 'Enabled',
                        '0' => 'Disabled',
                    ]),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('cluster_id')->orderBy('sort_order')->orderBy('name'))
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTemplates::route('/'),
            'create' => CreateTemplate::route('/create'),
            'edit' => EditTemplate::route('/{record}/edit'),
        ];
    }
}
