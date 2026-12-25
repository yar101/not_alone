<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationOtpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $code,
        public int $ttlMinutes = 10,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Код подтверждения электронной почты — Not Alone')
            ->greeting('Здравствуйте!')
            ->line('Ваш одноразовый код для подтверждения электронной почты:')
            ->line("**{$this->code}**")
            ->line("Код действует {$this->ttlMinutes} минут. Никому не передавайте этот код.")
            ->line('Обратите внимание: неподтверждённые аккаунты автоматически удаляются через 24 часа после регистрации.');
    }
}
