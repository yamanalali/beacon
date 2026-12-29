<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionUsageNotification extends Notification
{
    public function __construct(
        public readonly int $remaining,
        public readonly int $limit,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription_usage',
            'title' => 'تنبيه حد العمليات',
            'message' => 'تبقى لديك '.$this->remaining.' عملية من أصل '.$this->limit.' ضمن باقتك.',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('تنبيه حد العمليات')
            ->line('تبقى لديك '.$this->remaining.' عملية من أصل '.$this->limit.' ضمن باقتك.');
    }
}
