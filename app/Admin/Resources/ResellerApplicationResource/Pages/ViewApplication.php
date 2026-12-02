<?php

namespace App\Admin\Resources\ResellerApplicationResource\Pages;

use App\Admin\Resources\ResellerApplicationResource;
use App\ResellerCore\Application;
use App\ResellerCore\KycOcr;
use App\ResellerCore\Workflow;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewApplication extends ViewRecord
{
    protected static string $resource = ResellerApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->reviewAction('start_review', 'Start review', ['pending']),
            $this->reviewAction('request_information', 'Request information', ['pending', 'under_review'], 'Message to customer'),
            $this->reviewAction('approve', 'Approve', ['pending', 'under_review'])->requiresConfirmation(),
            $this->reviewAction('reject', 'Reject', Application::OPEN, 'Reason shown to customer')->requiresConfirmation(),
            Action::make('scanKycDocument')->label(__('reseller.ocr.action'))
                ->visible(fn () => KycOcr::canScan(auth()->user()))
                ->requiresConfirmation()
                ->modalDescription(__('reseller.ocr.description'))
                ->action(function (): void {
                    $result = KycOcr::scan(auth()->user(), $this->getRecord());
                    Notification::make()->title(__("reseller.ocr.$result"))->send();
                }),
            $this->reviewAction('note', 'Add internal note', Application::STATUSES, 'Private administrator note'),
        ];
    }

    private function reviewAction(string $action, string $label, array $states, ?string $messageLabel = null): Action
    {
        $result = Action::make($action)->label($label)
            ->visible(fn () => in_array($this->getRecord()->status, $states, true)
                && auth()->user()->hasPermission('admin.reseller.applications.' . (in_array($action, ['approve', 'reject'], true) ? 'decide' : 'review')))
            ->action(function (array $data) use ($action): void {
                try {
                    Workflow::review(auth()->user(), $this->getRecord(), $action, $data['message'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->validator->errors()->first())->danger()->send();
                    return;
                }
                $this->getRecord()->refresh();
                Notification::make()->title('Application updated')->success()->send();
            });

        return $messageLabel ? $result->schema([Textarea::make('message')->label($messageLabel)->required()->maxLength(4000)]) : $result;
    }
}
