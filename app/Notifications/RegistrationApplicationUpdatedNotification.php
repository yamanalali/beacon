<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationApplicationUpdatedNotification extends Notification
{
    public function __construct(public readonly string $businessName) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'registration_application_updated',
            'title' => 'استكمال طلب انضمام',
            'message' => 'استكمل العميل بيانات طلب الانضمام لمنشأة '.$this->businessName.'.',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('استكمال طلب انضمام')
            ->line('استكمل العميل بيانات طلب الانضمام لمنشأة '.$this->businessName.'.');
    }
}
