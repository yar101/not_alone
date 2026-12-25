<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportChatEntityCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_support_chat_with_report_entity_card(): void
    {
        $admin = Admin::create([
            'name' => 'SupAdmin',
            'email' => 'sup-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = UserReport::create([
            'reporter_id' => $reporter->id,
            'reported_id' => $reported->id,
            'reason' => 'spam',
            'details' => 'Спам в личные сообщения',
            'status' => 'pending',
        ]);

        $res = $this->actingAs($admin, 'admin')
            ->postJson(route('admin.support.store'), [
                'user_id' => $reporter->id,
                'entity' => [
                    'entity_type' => 'report',
                    'entity_id' => $report->id,
                ],
            ])
            ->assertOk();

        $convId = $res->json('id');
        $this->assertNotNull($convId);
        $this->assertTrue(Conversation::where('id', $convId)->where('is_support', true)->exists());

        $msg = Message::where('conversation_id', $convId)->where('type', 'entity_card')->firstOrFail();
        $this->assertSame('report', $msg->metadata['entity_type']);
        $this->assertSame($report->id, $msg->metadata['entity_id']);
        $this->assertStringContainsString('Спам в личные сообщения', $msg->metadata['summary']);
    }
}
