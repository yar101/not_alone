<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AnnualPayoutSummaryNotification;
use App\Services\AnnualPayoutSummaryService;
use Illuminate\Console\Command;

class SendAnnualPayoutSummaryCommand extends Command
{
    protected $signature = 'payouts:send-annual-summary {--year= : Calendar year (defaults to previous year)}';

    protected $description = 'Рассылает айдолам годовую сводку начислений и выплат до 1 марта (п. 7.4 Оферты).';

    public function handle(AnnualPayoutSummaryService $service): int
    {
        $year = $this->option('year') ? (int) $this->option('year') : (int) now()->subYear()->year;
        $sent = 0;

        User::where('is_idol', true)
            ->orderBy('id')
            ->chunk(100, function ($idols) use ($service, $year, &$sent) {
                foreach ($idols as $idol) {
                    $summary = $service->build($idol, $year);
                    if ($summary['totals']['accrued_net'] <= 0 && $summary['totals']['withdrawals'] <= 0) {
                        continue;
                    }
                    $idol->notify(new AnnualPayoutSummaryNotification(
                        $year,
                        $summary['totals']['accrued_net'],
                        $summary['totals']['withdrawals'],
                    ));
                    $sent++;
                }
            });

        $this->info("Sent {$sent} annual payout summary notification(s) for {$year}.");

        return self::SUCCESS;
    }
}
