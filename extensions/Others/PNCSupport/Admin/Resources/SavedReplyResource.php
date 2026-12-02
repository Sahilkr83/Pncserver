<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\PNCSupport\Admin\Concerns\GuardedByPermission;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SavedReplyResource\Pages\ManageSavedReplies;
use Paymenter\Extensions\Others\PNCSupport\Models\SavedReply;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Placeholders;

class SavedReplyResource extends Resource
{
    use GuardedByPermission;

    protected static ?string $model = SavedReply::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-chat-quote-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Saved Replies';

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'saved reply';

    protected static function permission(): string
    {
        return 'admin.pncsupport.replies.manage';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('category')->required()->maxLength(80)->default('General')
                ->helperText('Replies are grouped by category when staff insert them.'),
            TextInput::make('title')->required()->maxLength(120),
            Textarea::make('body')->required()->rows(8)->columnSpanFull()->maxLength(10000)
                ->helperText('Placeholders: ' . Placeholders::HELP . '. Markdown is supported.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')->badge()->sortable()->searchable(),
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('body')->limit(70)->color('gray'),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($record) => AuditLog::record('saved_reply.updated', 'saved_reply', $record->id)),
                DeleteAction::make()->after(fn ($record) => AuditLog::record('saved_reply.deleted', 'saved_reply', $record->id)),
            ])
            ->defaultSort('category');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSavedReplies::route('/')];
    }
}
