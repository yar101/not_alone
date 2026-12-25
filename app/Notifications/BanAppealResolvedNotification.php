<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BanAppealResolvedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $decision,
        public ?string $adminComment = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->decision === 'approved';
        $mail = (new MailMessage)
            ->subject($approved ? 'Апелляция удовлетворена — Not Alone' : 'Решение по апелляции — Not Alone')
            ->greeting('Здравствуйте!')
            ->line($approved
                ? 'Ваша апелляция удовлетворена. Блокировка аккаунта снята, запись из закрытого Реестра заблокированных удалена.'
                : 'Ваша апелляция рассмотрена и отклонена. Блокировка аккаунта остаётся в силе.');

        if ($this->adminComment) {
            $mail->line("Комментарий модератора: {$this->adminComment}");
        }

        return $mail;
    }
}
