<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\OvhAccountResource\Pages;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\OvhAccountResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhAccount;
use Paymenter\Extensions\Servers\VirtPanel\Services\OvhOrderService;

class EditOvhAccount extends EditRecord
{
    protected static string $resource = OvhAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testCredentials')
                ->label('Test credentials')
                ->icon('heroicon-o-signal')
                ->rateLimit(5)
                ->authorize('update')
                ->action(function (OvhAccount $record) {
                    try {
                        $me = $record->api()->me();

                        Notification::make()
                            ->title('Connected to ' . $record->name)
                            ->body('Account ' . ($me['nichandle'] ?? '?')
                                . (!empty($me['name']) ? ' (' . trim(($me['firstname'] ?? '') . ' ' . $me['name']) . ')' : '')
                                . ' — subsidiary ' . ($me['ovhSubsidiary'] ?? $record->defaultSubsidiary()))
                            ->success()
                            ->send();
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('OVH credentials for ' . $record->name . ' failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('checkPaymentMethod')
                ->label('Check payment method')
                ->icon('heroicon-o-credit-card')
                ->rateLimit(5)
                ->authorize('update')
                ->action(function (OvhAccount $record) {
                    try {
                        if ((new OvhOrderService)->hasDefaultPaymentMean($record)) {
                            Notification::make()
                                ->title('Valid default payment method found')
                                ->body('Auto-purchase can charge the account\'s default payment method.')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('No valid default payment method')
                                ->body('Auto-purchase requires a default payment method in the "valid" state — add one in the OVH manager or every auto-purchase will fail before any cart is created.')
                                ->warning()
                                ->persistent()
                                ->send();
                        }
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Payment method check failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            DeleteAction::make(),
        ];
    }
}
