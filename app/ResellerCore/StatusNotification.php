<?php

namespace App\ResellerCore;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StatusNotification extends Notification
{
    public function __construct(private string $action, private bool $admin = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('reseller.notification_subject'))
            ->line(__('reseller.events.' . $this->action))
            ->action(__('reseller.view_update'), $this->admin
                ? route('filament.admin.resources.reseller-applications.index')
                : route('reseller.show'));
    }
}
