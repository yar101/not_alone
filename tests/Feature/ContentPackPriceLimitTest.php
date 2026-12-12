<?php

use App\Models\Admin;
use App\Models\ContentPack;
use App\Models\ContentPackChangeRequest;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createPackLimitAdmin(): Admin
{
    return Admin::create([
        'name' => 'Admin Pack',
        'email' => 'admin_pack_'.uniqid().'@example.com',
        'password' => bcrypt('password'),
    ]);
}

test('admin can view and update content pack price limits', function () {
    $admin = createPackLimitAdmin();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.content-packs.price-limits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/ContentPacks/PriceLimits')
            ->where('settings.min_price', 100)
            ->where('settings.max_price', 10000)
        );

    // Invalid: low_rating_max_price > max_price
    $this->actingAs($admin, 'admin')
        ->patch(route('admin.content-packs.price-limits.update'), [
            'min_price' => 200,
            'max_price' => 5000,
            'low_rating_max_price' => 6000,
        ])
        ->assertSessionHasErrors(['low_rating_max_price']);

    // Invalid: low_rating_max_price < min_price
    $this->actingAs($admin, 'admin')
        ->patch(route('admin.content-packs.price-limits.update'), [
            'min_price' => 200,
            'max_price' => 5000,
            'low_rating_max_price' => 100,
        ])
        ->assertSessionHasErrors(['low_rating_max_price']);

    // Valid update
    $this->actingAs($admin, 'admin')
        ->patch(route('admin.content-packs.price-limits.update'), [
            'min_price' => 250,
            'max_price' => 8000,
            'low_rating_max_price' => 1200,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect((int) PlatformSetting::get('content_pack_price_min'))->toBe(250)
        ->and((int) PlatformSetting::get('content_pack_price_max'))->toBe(8000)
        ->and((int) PlatformSetting::get('content_pack_low_rating_max_price'))->toBe(1200);
});

test('content pack store and updatePrice enforce min, max and low rating limits', function () {
    Storage::fake('public');
    Bus::fake();

    PlatformSetting::set('rating_low_threshold', 30);
    PlatformSetting::set('content_pack_price_min', 200);
    PlatformSetting::set('content_pack_price_max', 5000);
    PlatformSetting::set('content_pack_low_rating_max_price', 1000);

    $lowIdol = User::factory()->create(['is_idol' => true, 'rating' => 20]);
    $normalIdol = User::factory()->create(['is_idol' => true, 'rating' => 60]);

    $photo = UploadedFile::fake()->image('photo.jpg', 400, 400);

    // Below min
    $this->actingAs($normalIdol)
        ->postJson(route('content-packs.store'), [
            'title' => 'My Pack',
            'price' => 100,
            'photos' => [$photo],
            'cover_index' => 0,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['price']);

    // Low rating idol above low_rating_max_price (1500 > 1000)
    $this->actingAs($lowIdol)
        ->postJson(route('content-packs.store'), [
            'title' => 'Low Rating Pack',
            'price' => 1500,
            'photos' => [$photo],
            'cover_index' => 0,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['price']);

    // Normal idol allowed at 3000 (<= 5000)
    $this->actingAs($normalIdol)
        ->postJson(route('content-packs.store'), [
            'title' => 'Normal Pack',
            'price' => 3000,
            'photos' => [$photo],
            'cover_index' => 0,
        ])
        ->assertOk();

    // Published pack inline updatePrice respects limits
    $pack = ContentPack::create([
        'user_id' => $lowIdol->id,
        'title' => 'Existing Pack',
        'price' => 500,
        'status' => 'published',
        'published_at' => now(),
    ]);

    $this->actingAs($lowIdol)
        ->patchJson(route('content-packs.price', $pack), ['price' => 1500])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['price']);

    $this->actingAs($lowIdol)
        ->patchJson(route('content-packs.price', $pack), ['price' => 800])
        ->assertOk();

    // Change request fix also enforces limits
    $cr = ContentPackChangeRequest::create([
        'content_pack_id' => $pack->id,
        'changed_fields' => ['price'],
        'pending_price' => 900,
        'status' => 'has_remarks',
        'flagged_fields' => ['price'],
    ]);

    $this->actingAs($lowIdol)
        ->postJson(route('content-packs.fix-change-request', $pack), ['price' => 1200])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['price']);

    $this->actingAs($lowIdol)
        ->postJson(route('content-packs.fix-change-request', $pack), ['price' => 950])
        ->assertOk();

    expect($cr->fresh()->pending_price)->toBe(950);
});
