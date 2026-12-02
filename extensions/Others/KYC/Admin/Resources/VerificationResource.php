<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\KYC\Admin\Resources\VerificationResource\Pages\ListVerifications;
use Paymenter\Extensions\Others\KYC\Models\Verification;
use Paymenter\Extensions\Others\KYC\Services\KycService;

class VerificationResource extends Resource
{
    protected static ?string $model = Verification::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC KYC';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Verifications';

    protected static ?string $modelLabel = 'KYC verification';

    protected static ?string $slug = 'kyc-verifications';

    public static function canViewAny(): bool
    {
        return KycService::staffCan(auth()->user(), 'admin.kyc.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Verification::where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    protected static function canReview(): bool
    {
        return KycService::staffCan(auth()->user(), 'admin.kyc.review');
    }

    public static function table(Table $table): Table
    {
        $reason = fn (string $label) => [Textarea::make('reason')->label($label)->required()->maxLength(500)];
        $done = fn (string $t) => Notification::make()->title($t)->success()->send();

        return $table
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('user.email')->label('Customer')->searchable()->description(fn ($record) => trim(($record->user?->first_name ?? '') . ' ' . ($record->user?->last_name ?? ''))),
                TextColumn::make('doc_kind')->label('Document')->formatStateUsing(fn ($state) => $state ? __('kyc::messages.k_' . $state) : '—'),
                TextColumn::make('full_name')->label('Name on document')->toggleable(),
                TextColumn::make('masked_number')->label('Number')->state(fn ($record) => $record->masked_number ?: '—')->toggleable(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'approved', 'waived' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'gray',
                }),
                TextColumn::make('documents_count')->counts('documents')->label('Docs'),
                TextColumn::make('held')->label('Held services')->state(fn ($record) => $record->holds()->where('state', 'held')->count()),
                TextColumn::make('submitted_at')->dateTime()->sortable(),
                TextColumn::make('deadline_at')->dateTime()->toggleable(),
                TextColumn::make('reason')->limit(40)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'unverified' => 'Not submitted', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'waived' => 'Waived',
                ]),
            ])
            ->recordActions([
                Action::make('documents')->icon('heroicon-o-document-magnifying-glass')->slideOver()
                    ->modalHeading('Documents')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(function ($record) {
                        KycService::audit('view_details', $record->user_id, auth()->id());

                        return view('kyc::admin.documents', ['record' => $record->load('documents')]);
                    }),
                Action::make('approve')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
                    ->visible(fn ($record) => static::canReview() && in_array($record->status, ['pending', 'rejected', 'unverified']))
                    ->action(function ($record) use ($done) {
                        KycService::approve($record, auth()->id());
                        $done('Approved. Held services are being provisioned.');
                    }),
                Action::make('reject')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn ($record) => static::canReview() && $record->status === 'pending')
                    ->schema($reason('Rejection reason (shown to customer)'))
                    ->action(function ($record, array $data) use ($done) {
                        KycService::reject($record, auth()->id(), $data['reason']);
                        $done('Rejected.');
                    }),
                Action::make('waive')->icon('heroicon-o-shield-check')->color('gray')
                    ->visible(fn ($record) => static::canReview() && !in_array($record->status, ['approved', 'waived']))
                    ->schema($reason('Reason for waiving verification (audited)'))
                    ->action(function ($record, array $data) use ($done) {
                        KycService::waive($record, auth()->id(), $data['reason']);
                        $done('Verification waived.');
                    }),
                Action::make('bypass')->label('Provision (bypass)')->icon('heroicon-o-forward')->color('warning')
                    ->visible(fn ($record) => static::canReview() && $record->holds()->where('state', 'held')->exists())
                    ->schema($reason('Reason for provisioning without verification (audited)'))
                    ->action(function ($record, array $data) use ($done) {
                        $n = KycService::bypass($record, auth()->id(), $data['reason']);
                        $done("Provisioning {$n} held service(s).");
                    }),
                Action::make('purge')->label('Delete documents')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn ($record) => KycService::staffCan(auth()->user(), 'admin.kyc.delete') && $record->documents()->exists())
                    ->action(function ($record) use ($done) {
                        $record->documents->each(fn ($d) => KycService::deleteDocument($d, auth()->id()));
                        $done('Documents deleted.');
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListVerifications::route('/')];
    }
}
