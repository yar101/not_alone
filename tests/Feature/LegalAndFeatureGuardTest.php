<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\IdolApplication;
use App\Models\LegalAcceptance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Notifications\LegalOtpNotification;
use App\Services\AgentReportService;
use App\Services\LegalAcceptanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegalAndFeatureGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_donations_routes_are_blocked_by_feature_guard_by_default(): void
    {
        config(['features.donations' => false]);

        $donor = User::factory()->create(['email_verified_at' => now()]);
        $idol = User::factory()->create(['is_idol' => true, 'email_verified_at' => now()]);

        $this->actingAs($donor)
            ->postJson(route('users.donate', $idol), ['amount' => 200])
            ->assertNotFound();

        $this->actingAs($idol)
            ->getJson(route('users.donations', $idol))
            ->assertNotFound();
    }

    public function test_donations_routes_work_when_feature_flag_enabled(): void
    {
        config(['features.donations' => true]);

        $idol = User::factory()->create(['is_idol' => true, 'email_verified_at' => now()]);

        $this->actingAs($idol)
            ->getJson(route('users.donations', $idol))
            ->assertOk();
    }

    public function test_public_legal_pages_are_accessible(): void
    {
        $paths = [
            '/terms',
            '/agent-offer',
            '/tariffs',
            '/pep-agreement',
            '/privacy',
            '/rules',
            '/consents/pd',
            '/consents/pd-idol',
            '/consents/pd-spread',
            '/consents/marketing',
        ];

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }

        $this->get('/consents/cookie')->assertNotFound();
        $this->get('/consents/cookies')->assertNotFound();

        $service = app(LegalAcceptanceService::class);
        $pdHash = $service->getDocumentHash('consent_pd');
        $pdIdolHash = $service->getDocumentHash('consent_pd_idol');
        $spreadHash = $service->getDocumentHash('consent_pd_spread');
        $marketingHash = $service->getDocumentHash('consent_marketing');

        $this->assertCount(4, array_unique([$pdHash, $pdIdolHash, $spreadHash, $marketingHash]));

        $this->assertStringNotContainsString('распространение моих персональных данных', $service->getDocumentContent('consent_pd')['markdown']);
        $this->assertStringNotContainsString('рекламного характера', $service->getDocumentContent('consent_pd')['markdown']);
        $this->assertStringNotContainsString('cookie', mb_strtolower($service->getDocumentContent('consent_pd')['markdown']));

        $contactsVue = file_get_contents(resource_path('js/Pages/Contacts/Index.vue'));
        $helpModalVue = file_get_contents(resource_path('js/Components/Site/HelpModal.vue'));
        foreach (['t.me/no_alone', '@no_alone', 'adm@na.ru'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $contactsVue);
            $this->assertStringNotContainsString($forbidden, $helpModalVue);
        }

        foreach (glob(base_path('docs/legal/public/*.md')) as $docPath) {
            $content = file_get_contents($docPath);
            $this->assertDoesNotMatchRegularExpression('/PayAnyWay|payanyway|МОНЕТА|ЕАЭС|Украин/u', $content, "Forbidden stale term found in {$docPath}");
        }

        $this->assertFileExists(base_path('docs/legal/internal/06d_cookie_notice.md'));
        $this->assertFileExists(base_path('docs/legal/internal/08_ip_internal_docs_checklist.md'));
        $this->assertSame([], glob(base_path('docs/legal/*.md')));
    }

    public function test_registration_requires_separate_checkboxes_and_logs_legal_acceptances(): void
    {
        $base = [
            'name' => 'TestUser_1',
            'gender' => 'male',
            'birth_date' => now()->subYears(22)->toDateString(),
            'email' => 'legaltest@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ];

        $this->post('/register', $base)
            ->assertSessionHasErrors(['is_adult', 'accept_terms', 'accept_pd']);

        $this->post('/register', array_merge($base, [
            'is_adult' => true,
            'accept_terms' => true,
            'accept_pd' => true,
            'accept_marketing' => true,
        ]))->assertRedirect(route('profile', absolute: false));

        $user = User::where('email', 'legaltest@example.com')->firstOrFail();

        $types = LegalAcceptance::where('user_id', $user->id)->pluck('document_type')->all();
        $this->assertContains('terms', $types);
        $this->assertContains('rules', $types);
        $this->assertContains('pep_agreement', $types);
        $this->assertContains('consent_pd', $types);
        $this->assertContains('consent_marketing', $types);

        $acceptance = LegalAcceptance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(64, strlen($acceptance->document_sha256));

        $this->expectException(\LogicException::class);
        $acceptance->update(['document_version' => 'hacked']);
    }

    public function test_idol_can_sign_agent_offer_and_spread_consent_with_email_otp(): void
    {
        Notification::fake();

        $idol = User::factory()->create([
            'is_idol' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($idol)
            ->postJson(route('profile.idol_onboarding.legal.send_otp'))
            ->assertOk();

        $capturedCode = null;
        Notification::assertSentTo($idol, LegalOtpNotification::class, function (LegalOtpNotification $notification) use (&$capturedCode) {
            $capturedCode = $notification->code;

            return strlen($notification->code) === 6;
        });

        $this->assertNotNull($capturedCode);

        $this->actingAs($idol)
            ->post(route('profile.idol_onboarding.legal.accept'), [
                'accept_agent_offer' => true,
                'accept_pd_spread' => true,
                'full_name' => 'Иванова Анна Сергеевна',
                'spread_categories' => [
                    'profile' => true,
                    'activity' => true,
                    'images' => true,
                    'voice' => false,
                ],
                'spread_prohibit_transfer' => true,
                'spread_conditions' => 'Не использовать в сторонней рекламе',
                'otp_code' => $capturedCode,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $service = app(LegalAcceptanceService::class);
        $this->assertTrue($service->hasAccepted($idol, 'agent_offer'));
        $this->assertTrue($service->hasAccepted($idol, 'pep_agreement'));
        $this->assertTrue($service->hasAccepted($idol, 'consent_pd_spread'));

        $spread = LegalAcceptance::where('user_id', $idol->id)
            ->where('document_type', 'consent_pd_spread')
            ->firstOrFail();
        $this->assertNotNull($spread->otp_log_id);
        $this->assertTrue((bool) ($spread->metadata['prohibit_transfer_to_third_parties'] ?? false));
        $this->assertNotEmpty($spread->metadata['full_name_encrypted'] ?? null);
        $this->assertStringNotContainsString('Иванова', json_encode($spread->metadata, JSON_UNESCAPED_UNICODE));

        $idol->refresh();
        $this->assertTrue((bool) ($idol->pd_spread_notice['prohibit_transfer_to_third_parties'] ?? false));
        $this->assertFalse((bool) ($idol->pd_spread_notice['categories']['voice'] ?? true));
        $this->assertStringNotContainsString('Иванова', json_encode($idol->pd_spread_notice, JSON_UNESCAPED_UNICODE));
    }

    public function test_agent_report_includes_closed_orders_and_content_packs_with_10_business_days_deadline(): void
    {
        PlatformSetting::set('platform_fee_percent', '8.0');
        PlatformSetting::set('order_customer_service_fee_percent', '0.0');

        $idol = User::factory()->create(['is_idol' => true]);
        $customer = User::factory()->create();
        $category = ServiceCategory::create(['name' => 'Категория тест']);
        $unit = ServiceTimeUnit::create(['name' => 'Час тест']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $unit->id,
            'name' => 'Услуга тест',
            'price' => 1000.00,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $month = Carbon::create(2026, 11, 15, 12, 0, 0);

        $closedOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Closed,
            'payout_released_at' => $month,
            'completed_at' => $month->copy()->subHour(),
            'created_at' => $month->copy()->subDays(2),
        ]);
        OrderItem::create([
            'order_id' => $closedOrder->id,
            'service_id' => $service->id,
            'price' => 1000.00,
            'quantity' => 1,
        ]);

        // Completed (not closed) order must be excluded
        $completedOrder = Order::factory()->create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Completed,
            'completed_at' => $month,
            'created_at' => $month,
        ]);
        OrderItem::create([
            'order_id' => $completedOrder->id,
            'service_id' => $service->id,
            'price' => 500.00,
            'quantity' => 1,
        ]);

        $pack = ContentPack::create([
            'user_id' => $idol->id,
            'title' => 'Тестовый пак',
            'price' => 500.00,
            'status' => 'published',
        ]);
        ContentPackPurchase::create([
            'content_pack_id' => $pack->id,
            'user_id' => $customer->id,
            'price_paid' => 500.00,
            'amount_charged' => 500.00,
            'purchased_at' => $month,
        ]);

        $report = app(AgentReportService::class)->generateMonthlyReport($idol, $month);

        $this->assertNotNull($report);
        $this->assertSame(2, $report->orders_count);
        $this->assertEquals(1500.00, (float) $report->gross_sales);
        $this->assertEquals(120.00, (float) $report->platform_fee_amount);
        $this->assertEquals(1380.00, (float) $report->net_payout_amount);
        $this->assertSame(
            now()->addWeekdays(10)->toDateString(),
            $report->acceptance_deadline->toDateString()
        );
    }

    public function test_default_tariffs_migration_values(): void
    {
        $this->assertSame('8.0', (string) PlatformSetting::get('platform_fee_percent'));
        $this->assertSame('0.0', (string) PlatformSetting::get('order_customer_service_fee_percent'));
        $this->assertSame('2300.0', (string) PlatformSetting::get('payout_min_threshold'));
    }

    public function test_idol_application_face_photo_is_deleted_immediately_after_approve_and_reject(): void
    {
        Storage::fake();
        Notification::fake();

        $admin = Admin::create([
            'name' => 'ModAdmin',
            'email' => 'modadmin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);

        // Approve flow
        $applicant1 = User::factory()->create(['is_idol' => false]);
        Storage::put('idol-photos/approve_face.jpg', 'fake-image-1');
        $app1 = IdolApplication::create([
            'user_id' => $applicant1->id,
            'face_photo_path' => 'idol-photos/approve_face.jpg',
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.applications.approve', $app1))
            ->assertRedirect();

        $app1->refresh();
        $this->assertSame('approved', $app1->status);
        $this->assertNull($app1->face_photo_path);
        $this->assertFalse(Storage::exists('idol-photos/approve_face.jpg'));

        // Reject flow
        $applicant2 = User::factory()->create(['is_idol' => false]);
        Storage::put('idol-photos/reject_face.jpg', 'fake-image-2');
        $app2 = IdolApplication::create([
            'user_id' => $applicant2->id,
            'face_photo_path' => 'idol-photos/reject_face.jpg',
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.applications.reject', $app2), [
                'rejection_reason' => 'Размытое фото',
            ])
            ->assertRedirect();

        $app2->refresh();
        $this->assertSame('rejected', $app2->status);
        $this->assertNull($app2->face_photo_path);
        $this->assertFalse(Storage::exists('idol-photos/reject_face.jpg'));
    }

    public function test_cleanup_processed_application_photos_command(): void
    {
        Storage::fake();

        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $u3 = User::factory()->create();
        $u4 = User::factory()->create();

        Storage::put('idol-photos/old_approved.jpg', '1');
        Storage::put('idol-photos/old_rejected.jpg', '2');
        Storage::put('idol-photos/still_pending.jpg', '3');

        $approved = IdolApplication::create(['user_id' => $u1->id, 'face_photo_path' => 'idol-photos/old_approved.jpg', 'status' => 'approved']);
        $rejected = IdolApplication::create(['user_id' => $u2->id, 'face_photo_path' => 'idol-photos/old_rejected.jpg', 'status' => 'rejected']);
        $pending = IdolApplication::create(['user_id' => $u3->id, 'face_photo_path' => 'idol-photos/still_pending.jpg', 'status' => 'pending']);
        $generated = IdolApplication::create(['user_id' => $u4->id, 'face_photo_path' => 'generated', 'status' => 'approved']);

        $this->artisan('applications:cleanup-photos --dry-run')->assertSuccessful();
        $this->assertTrue(Storage::exists('idol-photos/old_approved.jpg'));
        $this->assertNotNull($approved->refresh()->face_photo_path);

        $this->artisan('applications:cleanup-photos')->assertSuccessful();
        $this->assertFalse(Storage::exists('idol-photos/old_approved.jpg'));
        $this->assertFalse(Storage::exists('idol-photos/old_rejected.jpg'));
        $this->assertNull($approved->refresh()->face_photo_path);
        $this->assertNull($rejected->refresh()->face_photo_path);
        $this->assertTrue(Storage::exists('idol-photos/still_pending.jpg'));
        $this->assertSame('idol-photos/still_pending.jpg', $pending->refresh()->face_photo_path);
        $this->assertSame('generated', $generated->refresh()->face_photo_path);
    }

    public function test_payment_gateway_and_webhook_fail_closed_in_production(): void
    {
        $originalEnv = app()->environment();
        try {
            app()->detectEnvironment(fn () => 'production');

            config()->set('services.payment_gateway.driver', 'stub');
            $caughtStub = false;
            try {
                app(\App\Contracts\PaymentGatewayInterface::class);
            } catch (\RuntimeException) {
                $caughtStub = true;
            }
            $this->assertTrue($caughtStub, 'Stub driver must throw in production');

            config()->set('services.payment_gateway.driver', 'unknown_driver');
            $caughtUnknown = false;
            try {
                app(\App\Contracts\PaymentGatewayInterface::class);
            } catch (\RuntimeException) {
                $caughtUnknown = true;
            }
            $this->assertTrue($caughtUnknown, 'Unknown driver must throw in production');

            config()->set('services.payment_gateway.is_sandbox', true);
            config()->set('services.payment_gateway.webhook_secret', '');
            $webhook = app(\App\Services\Payments\PaymentWebhookService::class);
            $this->assertFalse($webhook->verifySignature('{}', 'test-signature', (string) now()->timestamp));
            $this->assertFalse($webhook->verifySignature('{}', '', (string) now()->timestamp));
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    }
}
