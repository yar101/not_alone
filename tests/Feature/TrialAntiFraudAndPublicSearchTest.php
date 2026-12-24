<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\UserIdolTrial;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialAntiFraudAndPublicSearchTest extends TestCase
{
    use RefreshDatabase;

    private function createIdolWithServices(bool $withTrial = true, float $paidPrice = 500.0): array
    {
        $idol = User::factory()->create(['is_idol' => true, 'email_verified_at' => now()]);
        $cat = ServiceCategory::first() ?? ServiceCategory::create(['name' => ['ru' => 'Общение тест']]);
        $unit = ServiceTimeUnit::first() ?? ServiceTimeUnit::create(['name' => ['ru' => 'Час тест']]);

        $paid = Service::create([
            'user_id' => $idol->id,
            'category_id' => $cat->id,
            'time_unit_id' => $unit->id,
            'name' => 'Платная услуга',
            'price' => $paidPrice,
            'is_active' => true,
            'is_trial' => false,
            'status' => 'approved',
        ]);

        $trial = null;
        if ($withTrial) {
            $trial = Service::create([
                'user_id' => $idol->id,
                'category_id' => $cat->id,
                'time_unit_id' => $unit->id,
                'name' => 'Пробная услуга',
                'price' => 0,
                'is_active' => true,
                'is_trial' => true,
                'status' => 'approved',
            ]);
        }

        return [$idol, $paid, $trial];
    }

    public function test_guest_can_access_public_search_payment_info_and_sitemap(): void
    {
        [$idol] = $this->createIdolWithServices(withTrial: true, paidPrice: 750.0);
        $client = User::factory()->create(['is_idol' => false, 'email_verified_at' => now()]);

        Order::factory()->create(['customer_id' => $client->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Completed]);
        Order::factory()->create(['customer_id' => $client->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Closed]);
        Order::factory()->create(['customer_id' => $client->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Cancelled]);

        $this->get('/payment-info')->assertOk();
        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemap->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('/search', $sitemap->getContent());
        $this->assertStringContainsString('/payment-info', $sitemap->getContent());

        $this->get('/search')
            ->assertOk()
            ->assertInertia(function ($page) use ($idol, $client) {
                $users = $page->toArray()['props']['users']['data'];
                $idolRow = collect($users)->firstWhere('id', $idol->id);
                $clientRow = collect($users)->firstWhere('id', $client->id);

                $this->assertNotNull($idolRow);
                $this->assertSame(2, $idolRow['active_services_count']);
                $this->assertSame(1, $idolRow['trial_services_count']);
                $this->assertEquals(750.0, $idolRow['min_service_price']);
                $this->assertSame(2, $idolRow['completed_orders_count']);

                $this->assertNotNull($clientRow);
                $this->assertSame(2, $clientRow['purchased_orders_count']);
            });

        $this->get(route('profile.show', $idol))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('completedOrdersCount', 2));

        $this->get(route('profile.show', $client))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('purchasedOrdersCount', 2));
    }

    public function test_trial_weekly_limit_blocks_fourth_trial_by_account_device_or_ip_and_releases_on_cancel(): void
    {
        PlatformSetting::set('trial_weekly_limit', '3');
        $service = app(OrderService::class);

        $customer1 = User::factory()->create(['email_verified_at' => now()]);
        $customer2 = User::factory()->create(['email_verified_at' => now()]);
        $customer3 = User::factory()->create(['email_verified_at' => now()]);

        [$idol1, , $trial1] = $this->createIdolWithServices(true, 500);
        [$idol2, , $trial2] = $this->createIdolWithServices(true, 500);
        [$idol3, , $trial3] = $this->createIdolWithServices(true, 500);
        [$idol4, , $trial4] = $this->createIdolWithServices(true, 500);

        $deviceHash = hash('sha256', 'device-A');
        $ip = '203.0.113.10';

        // 3 trials within 7 days succeed
        [$o1] = $service->createOrder($customer1, $idol1, [['id' => $trial1->id, 'quantity' => 1]], $ip, $deviceHash);
        $service->createOrder($customer1, $idol2, [['id' => $trial2->id, 'quantity' => 1]], $ip, $deviceHash);
        $service->createOrder($customer1, $idol3, [['id' => $trial3->id, 'quantity' => 1]], $ip, $deviceHash);

        // 4th by same account (different IP & device) MUST fail
        $this->expectExceptionMessage('Достигнут лимит бесплатных пробных заказов');
        try {
            $service->createOrder($customer1, $idol4, [['id' => $trial4->id, 'quantity' => 1]], '198.51.100.5', hash('sha256', 'device-B'));
        } catch (\DomainException $e) {
            // Also verify block by device token hash on different account & IP
            $deviceBlocked = false;
            try {
                $service->createOrder($customer2, $idol4, [['id' => $trial4->id, 'quantity' => 1]], '198.51.100.9', $deviceHash);
            } catch (\DomainException) {
                $deviceBlocked = true;
            }
            $this->assertTrue($deviceBlocked, 'Trial must be blocked by matching device token hash');

            // Also verify block by IP on different account & device
            $ipBlocked = false;
            try {
                $service->createOrder($customer3, $idol4, [['id' => $trial4->id, 'quantity' => 1]], $ip, hash('sha256', 'device-C'));
            } catch (\DomainException) {
                $ipBlocked = true;
            }
            $this->assertTrue($ipBlocked, 'Trial must be blocked by matching IP address');

            // Cancelling one trial frees up a weekly slot!
            $service->cancel($o1, $customer1, 'Передумал');
            $this->assertDatabaseMissing('user_idol_trials', ['order_id' => $o1->id]);

            [$o4] = $service->createOrder($customer1, $idol4, [['id' => $trial4->id, 'quantity' => 1]], $ip, $deviceHash);
            $this->assertNotNull($o4->id);

            // Re-throw original to satisfy expectExceptionMessage
            throw $e;
        }
    }

    public function test_old_trial_records_outside_7_day_window_do_not_block_new_trial(): void
    {
        PlatformSetting::set('trial_weekly_limit', '3');
        $service = app(OrderService::class);
        $customer = User::factory()->create(['email_verified_at' => now()]);
        [$idol, , $trial] = $this->createIdolWithServices(true, 500);

        for ($i = 0; $i < 3; $i++) {
            [$oldIdol] = $this->createIdolWithServices(false, 500);
            $oldOrder = Order::factory()->create(['customer_id' => $customer->id, 'idol_id' => $oldIdol->id, 'status' => OrderStatus::Closed]);
            $t = UserIdolTrial::create([
                'user_id' => $customer->id,
                'idol_id' => $oldIdol->id,
                'order_id' => $oldOrder->id,
                'ip_address' => '203.0.113.55',
                'device_token_hash' => hash('sha256', 'device-old'),
            ]);
            UserIdolTrial::where('id', $t->id)->update(['created_at' => now()->subDays(8)]);
        }

        [$newOrder] = $service->createOrder($customer, $idol, [['id' => $trial->id, 'quantity' => 1]], '203.0.113.55', hash('sha256', 'device-old'));
        $this->assertNotNull($newOrder->id);
    }
}
