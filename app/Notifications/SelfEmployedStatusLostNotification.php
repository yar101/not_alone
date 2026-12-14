<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

class SelfEmployedStatusLostNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SendsWebPush;

    public function __construct(private string $reason = 'status_lost') {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        $isLimit = $this->reason === 'limit_exceeded';

        return [
            'type' => 'npd_status_lost',
            'reason' => $this->reason,
            'url' => '/profile/idol-onboarding',
            'title' => $isLimit
                ? 'Превышен лимит дохода самозанятого (2.4 млн ₽)'
                : 'Утрачен статус самозанятого (НПД)',
            'message' => $isLimit
                ? 'Годовой доход превысил лимит 422-ФЗ (2.4 млн ₽). Выплаты и новые платные поступления приостановлены.'
                : 'ФНС не подтвердила активный статус плательщика НПД. Выплаты и новые платные поступления приостановлены до повторной проверки в настройках выплат.',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }

    protected function webPushTitle(): string
    {
        return $this->reason === 'limit_exceeded'
            ? 'Превышен лимит НПД (2.4 млн ₽)'
            : 'Утрачен статус самозанятого';
    }

    protected function webPushBody(): string
    {
        return 'Выплаты и приём платных заказов временно приостановлены. Проверьте статус в разделе «Выплаты».';
    }

    protected function webPushUrl(): string
    {
        return '/profile/idol-onboarding';
    }
}
