<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources\VerificationResource\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Paymenter\Extensions\Others\KYC\Models\Verification;
use Paymenter\Extensions\Others\KYC\Jobs\RequestExistingJob;
use Paymenter\Extensions\Others\KYC\Admin\Resources\VerificationResource;

class ListVerifications extends ListRecords
{
    protected static string $resource = VerificationResource::class;

    public function getTabs(): array
    {
        $tab = fn (string $label, string $status, string $color) => Tab::make($label)
            ->badge(Verification::where('status', $status)->count())->badgeColor($color)
            ->modifyQueryUsing(fn ($query) => $query->where('status', $status));

        return [
            'all' => Tab::make('All')->badge(Verification::count()),
            'pending' => $tab('Pending review', 'pending', 'warning'),
            'unverified' => $tab('Not submitted', 'unverified', 'gray'),
            'approved' => $tab('Approved', 'approved', 'success'),
            'rejected' => $tab('Rejected', 'rejected', 'danger'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('request_existing')->label('Request KYC from existing customers')->icon('heroicon-o-paper-airplane')
                ->color('warning')->requiresConfirmation()
                ->modalDescription('Emails every non-staff customer who has not been asked yet and starts their deadline (see "Verification deadline" in settings).')
                ->visible(fn () => \Paymenter\Extensions\Others\KYC\Services\KycService::staffCan(auth()->user(), 'admin.kyc.review'))
                ->action(function () {
                    RequestExistingJob::dispatch(auth()->id());
                    Notification::make()->title('Started. Customers are being emailed in the background.')->success()->send();
                }),
        ];
    }
}
