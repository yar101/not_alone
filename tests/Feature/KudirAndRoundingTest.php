<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\Donation;
use App\Models\KudirContribution;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Services\AgentReportService;
use App\Services\KudirReportService;
use App\Services\OrderService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KudirAndRoundingTest extends TestCase
{
    use RefreshDatabase;

    protected WalletService $walletService;

    protected KudirReportService $kudirService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->walletService = app(WalletService::class);
        $this->kudirService = app(KudirReportService::class);

        PlatformSetting::set('platform_fee_percent', 12.0);
        PlatformSetting::set('order_customer_service_fee_percent', 5.0);
        PlatformSetting::set('withdrawal_fee_percent', 0.0);
    }

    public function test_round_to_whole_ruble_follows_kudir_50_kopecks_rule(): void
    {
        $this->assertSame(0, $this->walletService->roundToWholeRuble(0.00));
        $this->assertSame(0, $this->walletService->roundToWholeRuble(0.49));
        $this->assertSame(1, $this->walletService->roundToWholeRuble(0.50));
        $this->assertSame(1, $this->walletService->roundToWholeRuble(0.51));
        $this->assertSame(100, $this->walletService->roundToWholeRuble(100.49));
        $this->assertSame(101, $this->walletService->roundToWholeRuble(100.50));
        $this->assertSame(124530, $this->walletService->roundToWholeRuble(124530.49));
        $this->assertSame(124531, $this->walletService->roundToWholeRuble(124530.50));
    }

    public function test_agent_report_matches_wallet_service_half_up_rounding(): void
    {
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        // Price 333.00 -> 12% = 39.96, 5% = 16.65
        // Price 101.00 -> 12% = 12.12, 5% = 5.05
        // Price 33.00 -> 12% = 3.96, 5% = 1.65
        // Let's also test an odd amount where truncation differs from half-up:
        // 12% of 21.00 = 2.52; 12% of 10.45 = 1.254 -> 1.25; 12% of 10.46 = 1.2552 -> 1.26 (bcdiv truncates to 1.25!)
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга',
            'price' => 333.00,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $orderService = app(OrderService::class);

        [$order] = $orderService->createOrder($customer, $idol, [['id' => $service->id, 'quantity' => 1]]);
        $orderService->accept($order, $idol);
        $payRes = $orderService->pay($order, $customer);
        $intent = \App\Models\PaymentIntent::findOrFail($payRes['payment_intent_id']);
        $payload = [
            'event_id' => 'evt_kudir_1',
            'event' => 'payment.succeeded',
            'data' => ['operation_id' => $intent->gateway_operation_id, 'amount' => (float) $intent->amount, 'payment_method' => 'sbp'],
        ];
        app(\App\Services\Payments\PaymentWebhookService::class)->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
        $orderService->confirmCompletion($order, $customer);

        $order->refresh();
        $this->assertEquals(OrderStatus::Completed, $order->status);
        $order->update(['status' => OrderStatus::Closed, 'payout_released_at' => now()]);

        // Manually test a fractional order total 10.46 (where 12% = 1.2552 -> 1.26 HALF_UP vs 1.25 bcdiv)
        $order2 = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Closed,
            'customer_service_fee' => 0.52,
            'customer_service_fee_percent' => 5.0,
        ]);
        $order2->items()->create(['service_id' => $service->id, 'quantity' => 1, 'price' => 10.46]);

        $report = app(AgentReportService::class)->generateMonthlyReport($idol, Carbon::now());
        $this->assertNotNull($report);

        // Order 1: 39.96, Order 2: roundFee(10.46, 12.0) = 1.26 -> total 41.22 (bcdiv would have given 41.21)
        $this->assertEquals(41.22, (float) $report->platform_fee_amount);
        $this->assertEquals(17.17, (float) $report->customer_service_fee_amount);
    }

    public function test_kudir_cumulative_periods_rounding_and_100_percent_ip_deduction(): void
    {
        $year = now()->year;
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        // Create Q1 donation: platform_fee = 100.40 (< 50 kop)
        $d1 = Donation::create([
            'donor_id' => $customer->id,
            'idol_id' => $idol->id,
            'amount' => 736.26,
            'amount_charged' => 836.66,
            'platform_fee' => 100.40,
            'withdrawal_fee' => 0.00,
            'idempotency_key' => 'test_kudir_d1',
        ]);
        $d1->forceFill(['created_at' => Carbon::create($year, 2, 15, 12, 0, 0)])->save();

        // Create Q2 donation: platform_fee = 200.10 -> cumulative H1 = 300.50 (>= 50 kop -> rounds to 301!)
        $d2 = Donation::create([
            'donor_id' => $customer->id,
            'idol_id' => $idol->id,
            'amount' => 1467.40,
            'amount_charged' => 1667.50,
            'platform_fee' => 200.10,
            'withdrawal_fee' => 0.00,
            'idempotency_key' => 'test_kudir_d2',
        ]);
        $d2->forceFill(['created_at' => Carbon::create($year, 5, 10, 12, 0, 0)])->save();

        // Paid contribution in Q1: 10.00 RUB (covers 100% of Q1 tax = 6 RUB!)
        KudirContribution::create([
            'paid_at' => Carbon::create($year, 3, 20)->toDateString(),
            'amount' => 10.00,
            'type' => 'fixed_ip',
            'description' => 'Взносы ИП за 1 кв.',
        ]);

        $report = $this->kudirService->buildYearlyReport($year);
        $periods = collect($report['periods'])->keyBy('key');

        // Q1: 100.40 -> rounded 100, tax 6% = 6, deduction = min(6, 10) = 6, payable = 0
        $this->assertEquals(100.40, $periods['q1']['income_exact']);
        $this->assertSame(100, $periods['q1']['income_rounded']);
        $this->assertSame(6, $periods['q1']['tax_calculated']);
        $this->assertSame(6, $periods['q1']['tax_deduction']);
        $this->assertSame(0, $periods['q1']['tax_payable_cumulative']);

        // H1: 300.50 -> rounded 301, tax 6% = 18.06 -> rounded 18, deduction = 10, payable = 8
        $this->assertEquals(300.50, $periods['h1']['income_exact']);
        $this->assertSame(301, $periods['h1']['income_rounded']);
        $this->assertSame(18, $periods['h1']['tax_calculated']);
        $this->assertSame(10, $periods['h1']['tax_deduction']);
        $this->assertSame(8, $periods['h1']['tax_payable_cumulative']);
        $this->assertSame(8, $periods['h1']['advance_to_pay']);
    }

    public function test_admin_can_view_kudir_manage_contributions_and_export_csv(): void
    {
        $admin = Admin::create([
            'name' => 'Admin Kudir',
            'email' => 'admin_kudir@example.com',
            'password' => bcrypt('password'),
        ]);

        $user = User::factory()->create();
        $year = now()->year;

        // Non-admin cannot access
        $this->actingAs($user, 'web')
            ->get('/admin/kudir')
            ->assertRedirect();

        // Admin can view
        $this->actingAs($admin, 'admin')
            ->get("/admin/kudir?year={$year}")
            ->assertOk();

        // Admin can store contribution
        $this->actingAs($admin, 'admin')
            ->post('/admin/kudir/contributions', [
                'paid_at' => "{$year}-03-15",
                'amount' => 12345.67,
                'type' => 'fixed_ip',
                'document_number' => 'ПП-101',
                'description' => 'Страховые взносы ИП',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('kudir_contributions', [
            'amount' => 12345.67,
            'document_number' => 'ПП-101',
        ]);

        // Admin can export CSV
        $response = $this->actingAs($admin, 'admin')
            ->get("/admin/export/kudir?year={$year}");

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }
}
