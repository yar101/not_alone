<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Wallet;
use App\Rules\NoLinks;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Mockery;
use Tests\TestCase;

class LegalQuickWinsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_destroy_blocks_banned_pending_reports_positive_balance_and_completed_orders(): void
    {
        $password = 'StrongPass123!';

        // 1. Banned user
        $banned = User::factory()->create([
            'password' => bcrypt($password),
            'is_banned' => true,
            'banned_until' => now()->addDays(10),
        ]);
        $this->actingAs($banned)->delete(route('settings.destroy'), ['password' => $password])
            ->assertSessionHasErrors();
        $this->assertNotSoftDeleted($banned);

        // 2. Pending report against user
        $reported = User::factory()->create(['password' => bcrypt($password)]);
        $reporter = User::factory()->create();
        UserReport::create([
            'reporter_id' => $reporter->id,
            'reported_id' => $reported->id,
            'reason' => 'spam',
            'details' => 'Тестовое обращение о нарушении правил',
            'status' => 'pending',
        ]);
        $this->actingAs($reported)->delete(route('settings.destroy'), ['password' => $password])
            ->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($reported);

        // 3. Positive pink balance
        $idol = User::factory()->create(['is_idol' => true, 'password' => bcrypt($password)]);
        Wallet::create([
            'user_id' => $idol->id,
            'is_active' => true,
        ])->forceFill([
            'pink_balance' => 150.00,
            'pink_held_balance' => 0.00,
        ])->save();
        $this->actingAs($idol)->delete(route('settings.destroy'), ['password' => $password])
            ->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($idol);

        // 4. Completed order (still inside 60-min dispute window)
        $withCompleted = User::factory()->create(['password' => bcrypt($password)]);
        $other = User::factory()->create(['is_idol' => true]);
        Order::factory()->create([
            'customer_id' => $withCompleted->id,
            'idol_id' => $other->id,
            'status' => OrderStatus::Completed,
        ]);
        $this->actingAs($withCompleted)->delete(route('settings.destroy'), ['password' => $password])
            ->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($withCompleted);

        // 5. Clean user can still delete account
        $clean = User::factory()->create(['password' => bcrypt($password)]);
        $this->actingAs($clean)->delete(route('settings.destroy'), ['password' => $password])
            ->assertRedirect('/');
        $this->assertSoftDeleted($clean);
    }

    public function test_no_links_blocks_phones_emails_obfuscations_and_messenger_prefixes_but_allows_prices(): void
    {
        $badInputs = [
            'Пиши на test@mail.ru',
            'Мой адрес user [at] gmail . com',
            'Звони +7 (999) 123-45-67',
            'Номер 89991234567',
            'tg: my_handle',
            'ватсап: 79991234567',
            'discord: user1234',
        ];

        foreach ($badInputs as $text) {
            $v = Validator::make(['field' => $text], ['field' => [new NoLinks]]);
            $this->assertTrue($v->fails(), "Expected NoLinks to fail for: {$text}");
        }

        $goodInputs = [
            'Люблю настольные игры и уютные беседы по вечерам!',
            'Услуга стоит 10 000 ₽, работаю с 2026 года',
            'Встречаемся на 30 минут в удобное время',
        ];

        foreach ($goodInputs as $text) {
            $v = Validator::make(['field' => $text], ['field' => [new NoLinks]]);
            $this->assertFalse($v->fails(), "Expected NoLinks to pass for: {$text}");
        }
    }

    public function test_profile_about_rejects_contacts_via_no_links(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->patch(route('profile.update.about'), ['about' => 'Пишите в tg: @my_channel'])
            ->assertSessionHasErrors('about');

        $this->actingAs($user)
            ->patch(route('profile.update.about'), ['about' => 'Обожаю общаться про кино и книги'])
            ->assertSessionHasNoErrors();
    }

    public function test_422fz_receipt_names_are_specific_for_orders_and_content_packs(): void
    {
        PlatformSetting::set('platform_fee_percent', '8.0');

        $customer = User::factory()->create(['email_verified_at' => now()]);
        $idol = User::factory()->create([
            'is_idol' => true,
            'email_verified_at' => now(),
            'inn' => '770708389300',
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
        ]);
        Wallet::create(['user_id' => $idol->id, 'is_active' => true])
            ->forceFill(['pink_balance' => 0, 'pink_held_balance' => 1000])
            ->save();

        $cat = ServiceCategory::create(['name' => 'Игровые сессии']);
        $unit = ServiceTimeUnit::create(['name' => 'Час']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $cat->id,
            'time_unit_id' => $unit->id,
            'name' => 'Совместная игра',
            'price' => 1000.00,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Completed,
            'completed_at' => now()->subHours(2),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'price' => 1000.00,
            'quantity' => 1,
        ]);

        $pack = ContentPack::create([
            'user_id' => $idol->id,
            'title' => 'Весенняя фотосессия',
            'price' => 500.00,
            'status' => 'published',
        ]);

        $intent = PaymentIntent::create([
            'user_id' => $customer->id,
            'idol_id' => $idol->id,
            'payable_type' => PaymentIntent::TYPE_CONTENT_PACK,
            'payable_id' => $pack->id,
            'amount' => 500.00,
            'service_amount' => 500.00,
            'status' => PaymentIntent::STATUS_PENDING,
            'gateway_driver' => 'stub',
            'gateway_operation_id' => 'op_pack_test_1',
            'payload' => ['pack_ids' => [$pack->id]],
        ]);

        $capturedNames = [];
        $mockGateway = Mockery::mock(PaymentGatewayInterface::class);
        $mockGateway->shouldReceive('checkSelfEmployedStatus')
            ->andReturn(['is_self_employed' => true, 'status' => 'active', 'limit_exceeded' => false]);
        $mockGateway->shouldReceive('registerSelfEmployedReceipt')
            ->twice()
            ->andReturnUsing(function (...$args) use (&$capturedNames) {
                $capturedNames[] = $args['serviceName'] ?? $args[2];

                return ['receipt_url' => 'https://lknpd.nalog.ru/mock'];
            });
        $this->app->instance(PaymentGatewayInterface::class, $mockGateway);

        $walletService = app(WalletService::class);
        $walletService->releaseHold($order);
        $walletService->settleContentPackIntent($intent, 'sbp');

        $this->assertCount(2, $capturedNames);
        $this->assertStringContainsString('Онлайн-услуга по заказу №'.$order->id, $capturedNames[0]);
        $this->assertStringContainsString('Совместная игра', $capturedNames[0]);
        $this->assertStringContainsString('Игровые сессии', $capturedNames[0]);
        $this->assertStringContainsString('Доступ к авторскому цифровому фото-набору «Весенняя фотосессия»', $capturedNames[1]);
        $this->assertStringContainsString('собственного создания', $capturedNames[1]);
    }

    public function test_admin_reports_csv_export_and_cookie_banner_and_i18n_keys(): void
    {
        $admin = Admin::create([
            'name' => 'ExportAdmin',
            'email' => 'exportadmin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        UserReport::create([
            'reporter_id' => $reporter->id,
            'reported_id' => $reported->id,
            'reason' => 'spam',
            'details' => '=cmd|test formula injection',
            'status' => 'pending',
        ]);

        $resp = $this->actingAs($admin, 'admin')->get(route('admin.export.reports'));
        $resp->assertOk();
        $resp->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $resp->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=cmd|test formula injection", $csv);

        $cookieBanner = file_get_contents(resource_path('js/Components/Site/CookieBanner.vue'));
        $this->assertStringContainsString('файлы куки (cookie)', $cookieBanner);
        $this->assertStringContainsString('na:cookie-consent', $cookieBanner);

        $ru = json_decode(file_get_contents(base_path('lang/ru.json')), true);
        $en = json_decode(file_get_contents(base_path('lang/en.json')), true);
        foreach (['common.error', 'help.loading', 'help.select_article', 'notification.type.review_dispute_rejected', 'profile.services.status.approved'] as $key) {
            $this->assertNotEmpty($ru[$key] ?? null, "Missing ru key: {$key}");
            $this->assertNotEmpty($en[$key] ?? null, "Missing en key: {$key}");
        }
    }
}
