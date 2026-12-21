<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LegalOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $code,
        public int $ttlMinutes = 10,
        public string $purposeLabel = 'подписания агентской оферты'
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Код подтверждения ПЭП: {$this->code}")
            ->greeting('Здравствуйте!')
            ->line("Ваш одноразовый код простой электронной подписи (63-ФЗ) для {$this->purposeLabel}:")
            ->line("**{$this->code}**")
            ->line("Код действует {$this->ttlMinutes} минут. Никому не сообщайте его.")
            ->line('Если вы не запрашивали подписание документов, просто проигнорируйте это письмо.');
    }
}
