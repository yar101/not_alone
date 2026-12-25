<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Review;
use App\Models\ReviewDispute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewDisputeBulkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_bulk_approve_and_reject_review_disputes(): void
    {
        Notification::fake();

        $admin = Admin::create([
            'name' => 'ModAdmin',
            'email' => 'mod-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $idol = User::factory()->create(['is_idol' => true, 'rating' => 50]);
        $rev1 = User::factory()->create();
        $rev2 = User::factory()->create();
        $rev3 = User::factory()->create();

        $r1 = Review::create(['reviewer_id' => $rev1->id, 'idol_id' => $idol->id, 'rating' => 1, 'text' => 'bad 1', 'is_hidden' => false]);
        $r2 = Review::create(['reviewer_id' => $rev2->id, 'idol_id' => $idol->id, 'rating' => 2, 'text' => 'bad 2', 'is_hidden' => false]);
        $r3 = Review::create(['reviewer_id' => $rev3->id, 'idol_id' => $idol->id, 'rating' => 3, 'text' => 'ok 3', 'is_hidden' => false]);

        $d1 = ReviewDispute::create(['review_id' => $r1->id, 'idol_id' => $idol->id, 'reason' => 'Клевета', 'status' => 'pending']);
        $d2 = ReviewDispute::create(['review_id' => $r2->id, 'idol_id' => $idol->id, 'reason' => 'Спам', 'status' => 'pending']);
        $d3 = ReviewDispute::create(['review_id' => $r3->id, 'idol_id' => $idol->id, 'reason' => 'Не согласна', 'status' => 'pending']);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.review-disputes.bulk-resolve'), [
                'ids' => [$d1->id, $d2->id],
                'decision' => 'approved',
                'admin_note' => 'Подтверждено нарушение правил',
            ])
            ->assertRedirect();

        $this->assertSame('approved', $d1->fresh()->status);
        $this->assertSame('approved', $d2->fresh()->status);
        $this->assertTrue((bool) $r1->fresh()->is_hidden);
        $this->assertTrue((bool) $r2->fresh()->is_hidden);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.review-disputes.bulk-resolve'), [
                'ids' => [$d3->id],
                'decision' => 'rejected',
                'admin_note' => 'Недостаточно оснований',
            ])
            ->assertRedirect();

        $this->assertSame('rejected', $d3->fresh()->status);
        $this->assertFalse((bool) $r3->fresh()->is_hidden);
    }
}
