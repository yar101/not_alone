<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelemostInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_idol_can_send_valid_telemost_invite_in_paid_order_only(): void
    {
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
        ]);

        $conv = Conversation::create(['order_id' => $order->id]);
        $conv->participants()->createMany([
            ['user_id' => $customer->id],
            ['user_id' => $idol->id],
        ]);

        // Reject arbitrary non-Telemost domain
        $this->actingAs($idol)
            ->postJson(route('conversations.telemost-invite', $conv), [
                'url' => 'https://evil.example/meet',
            ])
            ->assertStatus(422);

        // Customer cannot send invite
        $this->actingAs($customer)
            ->postJson(route('conversations.telemost-invite', $conv), [
                'url' => 'https://telemost.yandex.ru/j/123456',
            ])
            ->assertStatus(403);

        // Idol sends valid Telemost link
        $this->actingAs($idol)
            ->postJson(route('conversations.telemost-invite', $conv), [
                'url' => 'https://telemost.yandex.ru/j/123456',
                'title' => 'Созвон по заказу',
            ])
            ->assertOk()
            ->assertJsonPath('type', 'call_invite')
            ->assertJsonPath('metadata.provider', 'yandex_telemost');

        $this->assertTrue(Message::where('conversation_id', $conv->id)->where('type', 'call_invite')->exists());
    }
}
