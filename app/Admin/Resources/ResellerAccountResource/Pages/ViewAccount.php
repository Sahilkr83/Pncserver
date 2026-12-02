<?php

namespace App\Admin\Resources\ResellerAccountResource\Pages;

use App\Admin\Resources\ResellerAccountResource;
use App\ResellerCore\Workflow;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewAccount extends ViewRecord
{
    protected static string $resource = ResellerAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->statusAction('suspended', 'Suspend', ['active', 'pending_activation']),
            $this->statusAction('reinstated', 'Reinstate', ['suspended']),
        ];
    }

    private function statusAction(string $action, string $label, array $states): Action
    {
        return Action::make($action)->label($label)->requiresConfirmation()
            ->visible(fn () => in_array($this->getRecord()->status, $states, true))
            ->schema([Textarea::make('reason')->label('Reason shown to customer')->required()->maxLength(4000)])
            ->action(function (array $data) use ($action): void {
                try {
                    Workflow::manageAccount(auth()->user(), $this->getRecord(), $action, $data['reason'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->validator->errors()->first())->danger()->send();
                    return;
                }
                $this->getRecord()->refresh();
                Notification::make()->title('Reseller account updated')->success()->send();
            });
    }
}
