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
        $idol = User::factory()->create([
            'is_idol' => true,
            'is_profile_public' => true,
            'email_verified_at' => now(),
            'pd_spread_notice' => [
                'categories' => ['profile' => true, 'activity' => true, 'images' => true, 'voice' => true],
                'prohibit_transfer_to_third_parties' => false,
                'conditions' => null,
                'published_at' => now()->toIso8601String(),
            ],
        ]);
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
        $publicClient = User::factory()->create([
            'is_idol' => false,
            'is_profile_public' => true,
            'show_age' => false,
            'birth_date' => '1995-05-15',
            'email_verified_at' => now(),
        ]);
        $hiddenClient = User::factory()->create([
            'is_idol' => false,
            'is_profile_public' => false,
            'email_verified_at' => now(),
        ]);

        Order::factory()->create(['customer_id' => $publicClient->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Completed]);
        Order::factory()->create(['customer_id' => $publicClient->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Closed]);
        Order::factory()->create(['customer_id' => $publicClient->id, 'idol_id' => $idol->id, 'status' => OrderStatus::Cancelled]);

        $this->get('/payment-info')->assertOk();

        // /search redirects 301 to /catalog
        $this->get('/search')->assertRedirect('/catalog')->assertStatus(301);

        $robots = $this->get('/robots.txt')->assertOk();
        $this->assertStringContainsString('Sitemap: http', $robots->getContent());
        $this->assertStringContainsString('/sitemap.xml', $robots->getContent());

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemap->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('/catalog', $sitemap->getContent());
        $this->assertStringContainsString('/payment-info', $sitemap->getContent());

        // Default /catalog shows only idols and sets SecurityHeaders, never leaks birth_date
        $catalogResp = $this->get('/catalog')->assertOk();
        $catalogResp->assertHeader('X-Content-Type-Options', 'nosniff');
        $catalogResp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $catalogResp->assertInertia(function ($page) use ($idol, $publicClient, $hiddenClient) {
            $users = $page->toArray()['props']['users']['data'];
            $idolRow = collect($users)->firstWhere('id', $idol->id);

            $this->assertNotNull($idolRow);
            $this->assertArrayNotHasKey('birth_date', $idolRow);
            $this->assertSame(2, $idolRow['active_services_count']);
            $this->assertSame(1, $idolRow['trial_services_count']);
            $this->assertEquals(750.0, $idolRow['min_service_price']);
            $this->assertSame(2, $idolRow['completed_orders_count']);
            $this->assertNull(collect($users)->firstWhere('id', $publicClient->id));
            $this->assertNull(collect($users)->firstWhere('id', $hiddenClient->id));
        });

        // is_idol=all includes public clients (without birth_date and age when show_age=false), still excludes hidden clients
        $this->get('/catalog?is_idol=all')
            ->assertOk()
            ->assertInertia(function ($page) use ($publicClient, $hiddenClient) {
                $users = $page->toArray()['props']['users']['data'];
                $clientRow = collect($users)->firstWhere('id', $publicClient->id);

                $this->assertNotNull($clientRow);
                $this->assertArrayNotHasKey('birth_date', $clientRow);
                $this->assertNull($clientRow['age']);
                $this->assertSame(2, $clientRow['purchased_orders_count']);
                $this->assertNull(collect($users)->firstWhere('id', $hiddenClient->id));
            });

        // Age filter excludes users with show_age = false
        $this->get('/catalog?is_idol=all&age_from=18&age_to=60')
            ->assertOk()
            ->assertInertia(function ($page) use ($publicClient) {
                $users = $page->toArray()['props']['users']['data'];
                $this->assertNull(collect($users)->firstWhere('id', $publicClient->id));
            });

        $this->get(route('profile.show', $idol))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('completedOrdersCount', 2)
                ->where('profileUser.birth_date', null));

        $this->get(route('profile.show', $publicClient))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('purchasedOrdersCount', 2)
                ->where('profileUser.birth_date', null)
                ->where('profileUser.age', null));

        // Hidden client profile redirects guest to /catalog
        $this->get(route('profile.show', $hiddenClient))
            ->assertRedirect(route('users.catalog'));
    }

    public function test_idol_can_revoke_spread_consent_and_is_hidden_from_catalog(): void
    {
        [$idol] = $this->createIdolWithServices(withTrial: false, paidPrice: 500.0);

        $this->actingAs($idol)
            ->post(route('profile.idol_onboarding.legal.revoke_spread'))
            ->assertRedirect();

        $idol->refresh();
        $this->assertFalse((bool) $idol->is_profile_public);
        $this->assertNull($idol->pd_spread_notice);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $idol->id,
            'document_type' => 'consent_pd_spread_revoked',
        ]);

        $this->get('/catalog')
            ->assertOk()
            ->assertInertia(function ($page) use ($idol) {
                $users = $page->toArray()['props']['users']['data'];
                $this->assertNull(collect($users)->firstWhere('id', $idol->id));
            });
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
