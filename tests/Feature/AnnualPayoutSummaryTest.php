<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\AnnualPayoutSummaryNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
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
            ->assertJsonPath('totals.gross_total', 12000)
            ->assertJsonPath('totals.net_total', 12000)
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
        Notification::assertSentTo($idol, AnnualPayoutSummaryNotification::class, function ($notification) use ($idol, $year) {
            $data = $notification->toArray($idol);

            return str_contains($data['url'], 'tab=reports')
                && str_contains($data['url'], 'period=year')
                && str_contains($data['url'], "value={$year}");
        });
    }

    public function test_reports_support_week_month_year_and_exports_with_gross_net_split(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 25, 12, 0, 0, 'Europe/Moscow'));

        $idol = User::factory()->create([
            'is_idol' => true,
            'created_at' => CarbonImmutable::create(2025, 1, 10, 0, 0, 0, 'UTC'),
        ]);
        $wallet = $idol->getOrCreateWallet();

        // 2026-12-23 15:00 MSK = 12:00 UTC
        $txTime = CarbonImmutable::create(2026, 12, 23, 15, 0, 0, 'Europe/Moscow')->setTimezone('UTC');

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 1000.00,
            'balance_before' => 0,
            'balance_after' => 1000,
            'description' => 'Заказ',
            'created_at' => $txTime,
            'updated_at' => $txTime,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::PlatformFee,
            'status' => WalletTransactionStatus::Completed,
            'amount' => -80.00,
            'balance_before' => 1000,
            'balance_after' => 920,
            'description' => 'Комиссия',
            'created_at' => $txTime,
            'updated_at' => $txTime,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::PackSale,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 500.00,
            'balance_before' => 920,
            'balance_after' => 1420,
            'description' => 'Пак',
            'created_at' => $txTime,
            'updated_at' => $txTime,
        ]);

        // Non-pink transaction must be ignored
        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'rub',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 9999.00,
            'balance_before' => 0,
            'balance_after' => 0,
            'description' => 'Не pink',
            'created_at' => $txTime,
            'updated_at' => $txTime,
        ]);

        // PendingBank withdrawal must NOT be counted in withdrawals, only pending_bank_withdrawals
        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::Withdrawal,
            'status' => WalletTransactionStatus::PendingBank,
            'amount' => -400.00,
            'balance_before' => 1420,
            'balance_after' => 1020,
            'description' => 'В пути',
            'created_at' => $txTime,
            'updated_at' => $txTime,
        ]);

        // Earlier month same year to verify NPD annual total includes whole year
        $earlier = CarbonImmutable::create(2026, 6, 15, 12, 0, 0, 'Europe/Moscow')->setTimezone('UTC');
        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 10500.00,
            'balance_before' => 0,
            'balance_after' => 10500,
            'description' => 'Июньский заказ',
            'created_at' => $earlier,
            'updated_at' => $earlier,
        ]);

        // Week report (2026-12-21 .. 2026-12-27)
        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'week', 'value' => '2026-12-25']))
            ->assertOk()
            ->assertJsonCount(7, 'rows')
            ->assertJsonPath('period_key', '2026-12-21')
            ->assertJsonPath('totals.gross_total', 1500)
            ->assertJsonPath('totals.platform_fees', 80)
            ->assertJsonPath('totals.net_total', 1420)
            ->assertJsonPath('totals.withdrawals', 0)
            ->assertJsonPath('totals.pending_bank_withdrawals', 400)
            ->assertJsonPath('totals.npd_year_gross', 12000)
            ->assertJsonPath('totals.npd_year_used_percent', 0.5)
            ->assertJsonPath('flags.show_adjustments', false)
            ->assertJsonPath('navigation.can_go_next', false);

        // Month report (Dec 2026 -> 31 days)
        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'month', 'value' => '2026-12']))
            ->assertOk()
            ->assertJsonCount(31, 'rows')
            ->assertJsonPath('totals.gross_total', 1500)
            ->assertJsonPath('totals.npd_year_gross', 12000);

        // Year report (2026 -> 12 months)
        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'year', 'value' => '2026']))
            ->assertOk()
            ->assertJsonCount(12, 'rows')
            ->assertJsonPath('totals.gross_total', 12000)
            ->assertJsonPath('totals.net_total', 11920);

        // Exports work for all 3 periods
        foreach (['week', 'month', 'year'] as $period) {
            $csv = $this->actingAs($idol)
                ->get(route('wallet.reports.csv', ['period' => $period]))
                ->assertOk();
            $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
            $this->assertStringContainsString('1500.00', $csv->getContent());

            $pdf = $this->actingAs($idol)
                ->get(route('wallet.reports.pdf', ['period' => $period]))
                ->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
    }

    public function test_reports_use_moscow_timezone_and_order_payout_released_at(): void
    {
        $this->travelTo(CarbonImmutable::create(2027, 1, 10, 12, 0, 0, 'Europe/Moscow'));

        $customer = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create([
            'is_idol' => true,
            'created_at' => CarbonImmutable::create(2026, 1, 1, 0, 0, 0, 'UTC'),
        ]);
        $wallet = $idol->getOrCreateWallet();

        // 1) Pure UTC->MSK boundary: 2026-12-31 22:30 UTC = 2027-01-01 01:30 MSK
        $crossMidnightUtc = CarbonImmutable::create(2026, 12, 31, 22, 30, 0, 'UTC');
        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::PackSale,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 700.00,
            'balance_before' => 0,
            'balance_after' => 700,
            'description' => 'Пак после полуночи МСК',
            'created_at' => $crossMidnightUtc,
            'updated_at' => $crossMidnightUtc,
        ]);

        // 2) Order created in hold on Dec 31 23:30 MSK (20:30 UTC), released Jan 1 00:30 MSK (21:30 UTC)
        $createdUtc = CarbonImmutable::create(2026, 12, 31, 20, 30, 0, 'UTC');
        $releasedUtc = CarbonImmutable::create(2026, 12, 31, 21, 30, 0, 'UTC');

        $order = Order::forceCreate([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Closed,
            'completed_at' => $createdUtc,
            'payout_released_at' => $releasedUtc,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 2000.00,
            'balance_before' => 700,
            'balance_after' => 2700,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'description' => 'Заказ через новый год',
            'created_at' => $createdUtc,
            'updated_at' => $releasedUtc,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::PlatformFee,
            'status' => WalletTransactionStatus::Completed,
            'amount' => -160.00,
            'balance_before' => 2700,
            'balance_after' => 2540,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'description' => 'Комиссия заказа',
            'created_at' => $createdUtc,
            'updated_at' => $releasedUtc,
        ]);

        // December 2026 must be completely empty
        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'month', 'value' => '2026-12']))
            ->assertOk()
            ->assertJsonPath('totals.gross_total', 0)
            ->assertJsonPath('totals.platform_fees', 0)
            ->assertJsonPath('totals.net_total', 0);

        // January 2027 must contain BOTH pack sale (700) AND order payout (2000) + fee (160)
        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'month', 'value' => '2027-01']))
            ->assertOk()
            ->assertJsonPath('totals.gross_total', 2700)
            ->assertJsonPath('totals.platform_fees', 160)
            ->assertJsonPath('totals.net_total', 2540)
            ->assertJsonPath('rows.0.gross_total', 2700);
    }

    public function test_reports_handle_adjustments_and_donations_feature_flag(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 25, 12, 0, 0, 'Europe/Moscow'));

        $idol = User::factory()->create([
            'is_idol' => true,
            'created_at' => CarbonImmutable::create(2026, 1, 1, 0, 0, 0, 'UTC'),
        ]);
        $wallet = $idol->getOrCreateWallet();
        $nowUtc = CarbonImmutable::now('UTC');

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderPayout,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 1000.00,
            'balance_before' => 0,
            'balance_after' => 1000,
            'created_at' => $nowUtc,
            'updated_at' => $nowUtc,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::OrderClawback,
            'status' => WalletTransactionStatus::Completed,
            'amount' => -200.00,
            'balance_before' => 1000,
            'balance_after' => 800,
            'created_at' => $nowUtc,
            'updated_at' => $nowUtc,
        ]);

        WalletTransaction::forceCreate([
            'wallet_id' => $wallet->id,
            'user_id' => $idol->id,
            'currency' => 'pink',
            'type' => WalletTransactionType::AdminAdjustment,
            'status' => WalletTransactionStatus::Completed,
            'amount' => 50.00,
            'balance_before' => 800,
            'balance_after' => 850,
            'created_at' => $nowUtc,
            'updated_at' => $nowUtc,
        ]);

        Config::set('features.donations', false);

        $this->actingAs($idol)
            ->getJson(route('wallet.reports', ['period' => 'year', 'value' => '2026']))
            ->assertOk()
            ->assertJsonPath('flags.show_donations', false)
            ->assertJsonPath('flags.show_adjustments', true)
            ->assertJsonPath('totals.gross_total', 1000)
            ->assertJsonPath('totals.adjustments', -150)
            ->assertJsonPath('totals.net_total', 850);

        $csvHidden = $this->actingAs($idol)
            ->get(route('wallet.reports.csv', ['period' => 'year', 'value' => '2026']))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('Поддержка', $csvHidden);
        $this->assertStringContainsString('Споры / корр.', $csvHidden);

        Config::set('features.donations', true);

        $csvShown = $this->actingAs($idol)
            ->get(route('wallet.reports.csv', ['period' => 'year', 'value' => '2026']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Поддержка', $csvShown);
    }

    public function test_reports_enforce_access_and_bounds_and_wallet_props(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 25, 12, 0, 0, 'Europe/Moscow'));

        $client = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create([
            'is_idol' => true,
            'created_at' => CarbonImmutable::create(2025, 5, 1, 0, 0, 0, 'UTC'),
        ]);

        // Client forbidden
        $this->actingAs($client)->getJson(route('wallet.reports'))->assertForbidden();
        $this->actingAs($client)->get(route('wallet.reports.csv'))->assertForbidden();
        $this->actingAs($client)->get(route('wallet.reports.pdf'))->assertForbidden();

        // Invalid period / future / before minYear
        $this->actingAs($idol)->getJson(route('wallet.reports', ['period' => 'quarter']))->assertStatus(422);
        $this->actingAs($idol)->getJson(route('wallet.reports', ['period' => 'year', 'value' => '2024']))->assertStatus(422);
        $this->actingAs($idol)->getJson(route('wallet.reports', ['period' => 'year', 'value' => '2027']))->assertStatus(422);
        $this->actingAs($idol)->getJson(route('wallet.reports', ['period' => 'month', 'value' => '2027-01']))->assertStatus(422);
        $this->actingAs($idol)->getJson(route('wallet.reports', ['period' => 'week', 'value' => '2026-12-28']))->assertStatus(422);

        // Wallet page exposes reporting props
        $this->actingAs($idol)
            ->get(route('wallet.show', ['tab' => 'reports']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Wallet/Index')
                ->where('minReportYear', 2025)
                ->where('todayReportingDate', '2026-12-25')
            );
    }
}
