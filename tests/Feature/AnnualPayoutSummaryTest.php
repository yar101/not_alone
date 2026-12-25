<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\AnnualPayoutSummaryNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AnnualPayoutSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_idol_can_fetch_annual_summary_json_csv_and_pdf(): void
    {
        Notification::fake();

        $idol = User::factory()->create(['is_idol' => true, 'email' => 'idol-sum@example.com']);
        $wallet = $idol->getOrCreateWallet();
        $year = (int) now()->year;

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 12000,
            'balance_before' => 0,
            'balance_after' => 12000,
            'description' => 'Заказ #1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::Withdrawal,
            'status' => WalletTransactionStatus::Completed,
            'amount' => -5000,
            'balance_before' => 12000,
            'balance_after' => 7000,
            'description' => 'Выплата СБП',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($idol)
            ->getJson(route('wallet.annual-summary', $year))
            ->assertOk()
            ->assertJsonPath('totals.accrued_net', 12000)
            ->assertJsonPath('totals.withdrawals', 5000);

        $csvRes = $this->actingAs($idol)
            ->get(route('wallet.annual-summary.csv', $year))
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('12000.00', $csvRes->getContent());

        $pdfRes = $this->actingAs($idol)
            ->get(route('wallet.annual-summary.pdf', $year))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdfRes->getContent());

        $this->artisan('payouts:send-annual-summary', ['--year' => $year])->assertSuccessful();
        Notification::assertSentTo($idol, AnnualPayoutSummaryNotification::class);
    }
}
