<?php

namespace App\Notifications;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserBannedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $ruleReference,
        public string $bannedAtFormatted,
        public ?Carbon $bannedUntil,
        public string $fundsStatus,
        public string $appealUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $durationText = $this->bannedUntil
            ? 'до '.$this->bannedUntil->format('d.m.Y H:i')
            : 'бессрочно';

        return (new MailMessage)
            ->subject('Уведомление о блокировке аккаунта — Not Alone')
            ->greeting('Здравствуйте!')
            ->line("Ваш аккаунт заблокирован ({$durationText}).")
            ->line("Дата и время блокировки: {$this->bannedAtFormatted}.")
            ->line("Нарушенный пункт Правил / Оферты: {$this->ruleReference}.")
            ->line("Статус средств и выплат: {$this->fundsStatus}.")
            ->line('Последствия для данных: профиль деактивируется; ограниченный набор хэшированных идентификаторов хранится в закрытом Реестре заблокированных до 3 лет (п. 10.3 Оферты). При отмене блокировки запись удаляется в течение 3 рабочих дней.')
            ->line('Вы можете подать апелляцию в течение 30 календарных дней (срок рассмотрения — до 10 рабочих дней).')
            ->action('Подать апелляцию', $this->appealUrl);
    }
}
