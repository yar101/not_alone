<?php

namespace Tests\Feature;

use App\Models\ContentPack;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_pack_purchase_rejects_more_than_max_items(): void
    {
        PlatformSetting::set('content_pack_cart_max_items', 2);

        $buyer = User::factory()->create();
        $idol = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
        ]);

        $packs = collect();
        for ($i = 1; $i <= 3; $i++) {
            $packs->push(ContentPack::create([
                'user_id' => $idol->id,
                'title' => "Пак {$i}",
                'description' => 'Описание',
                'price' => 500,
                'status' => 'published',
            ]));
        }

        $this->actingAs($buyer)
            ->postJson(route('content-packs.purchase'), [
                'items' => $packs->pluck('id')->all(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }

    public function test_content_pack_purchase_rejects_cart_total_above_limit(): void
    {
        PlatformSetting::set('content_pack_cart_max_items', 10);
        PlatformSetting::set('content_pack_cart_max_total', 5000);

        $buyer = User::factory()->create();
        $idol = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
        ]);

        $p1 = ContentPack::create(['user_id' => $idol->id, 'title' => 'Пак A', 'description' => 'Desc', 'status' => 'published', 'price' => 3000]);
        $p2 = ContentPack::create(['user_id' => $idol->id, 'title' => 'Пак B', 'description' => 'Desc', 'status' => 'published', 'price' => 3000]);

        $this->actingAs($buyer)
            ->postJson(route('content-packs.purchase'), [
                'items' => [$p1->id, $p2->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', fn ($v) => str_contains((string) $v, 'превышает лимит'));
    }

    public function test_order_creation_rejects_total_above_order_max_limit(): void
    {
        PlatformSetting::set('order_max_total', 5000);

        $customer = User::factory()->create();
        $idol = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
        ]);
        $cat = ServiceCategory::create(['name' => ['ru' => 'Тест', 'en' => 'Test'], 'is_active' => true]);
        $unit = ServiceTimeUnit::create(['name' => ['ru' => 'час', 'en' => 'hour']]);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $cat->id,
            'time_unit_id' => $unit->id,
            'name' => 'Услуга',
            'price' => 3000,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $this->expectException(\DomainException::class);
        app(OrderService::class)->createOrder($customer, $idol, [['id' => $service->id, 'quantity' => 2]]);
    }
}
