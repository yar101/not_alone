<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AnnualPayoutSummaryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $year,
        public float $accruedNet,
        public float $withdrawals,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $accrued = number_format($this->accruedNet, 2, ',', ' ');
        $paid = number_format($this->withdrawals, 2, ',', ' ');

        return (new MailMessage)
            ->subject("Годовая сводка выплат за {$this->year} год — Not Alone")
            ->greeting('Здравствуйте!')
            ->line("В соответствии с п. 7.4 Агентской оферты готова ваша сводка начислений и выплат за {$this->year} календарный год.")
            ->line("Начислено: {$accrued} ₽. Выплачено по СБП: {$paid} ₽.")
            ->action('Открыть раздел «Отчёты» и скачать PDF / CSV', route('wallet.show', ['tab' => 'reports', 'period' => 'year', 'value' => $this->year]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'annual_payout_summary',
            'year' => $this->year,
            'title' => "Годовая сводка выплат за {$this->year} г.",
            'body' => 'Начислено: '.number_format($this->accruedNet, 2, ',', ' ').' ₽ · Выплачено СБП: '.number_format($this->withdrawals, 2, ',', ' ').' ₽',
            'url' => route('wallet.show', ['tab' => 'reports', 'period' => 'year', 'value' => $this->year]),
        ];
    }
}
