<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationApplicationDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $statusLabel,
        public readonly string $messageText,
        public readonly ?string $actionUrl = null,
        public readonly ?string $actionLabel = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('طلب الانضمام إلى منصة بيكون: '.$this->statusLabel)
            ->line($this->messageText);

        if ($this->actionUrl !== null) {
            $mail->action($this->actionLabel ?? 'فتح الرابط', $this->actionUrl);
        }

        return $mail;
    }
}
