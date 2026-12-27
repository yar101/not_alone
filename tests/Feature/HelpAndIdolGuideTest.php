<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\IdolGuideItem;
use App\Models\IdolGuideSection;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\HelpCenterSeeder;
use Database\Seeders\IdolGuideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HelpAndIdolGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_help_page_and_sitemap_work_for_guests(): void
    {
        $this->seed(HelpCenterSeeder::class);

        $this->get(route('help.index'))->assertOk();
        $this->getJson(route('help.data'))->assertOk()->assertJsonStructure(['categories']);
        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee('/help', false);
    }

    public function test_legacy_idol_guide_redirects_and_guide_is_available_to_all_verified_users(): void
    {
        $client = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create(['is_idol' => true]);

        $this->actingAs($client)
            ->get('/idol/guide')
            ->assertRedirect('/guide');

        $this->actingAs($client)->get(route('guide'))->assertOk();
        $this->actingAs($idol)->get(route('guide'))->assertOk();
    }

    public function test_guide_filters_sections_by_audience_and_resolves_placeholders(): void
    {
        $this->seed(IdolGuideSeeder::class);
        PlatformSetting::updateOrCreate(['key' => 'payout_min_threshold'], ['value' => '2500']);
        PlatformSetting::updateOrCreate(['key' => 'order_dispute_window_minutes'], ['value' => '45']);

        $hiddenSection = IdolGuideSection::create([
            'slug' => 'hidden-section',
            'audience' => 'all',
            'title' => 'Скрытый раздел',
            'sort_order' => 99,
            'is_active' => false,
        ]);
        IdolGuideItem::create([
            'section_id' => $hiddenSection->id,
            'slug' => 'hidden-item',
            'title' => 'Скрытый пункт',
            'content' => '<p>secret</p>',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $client = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create(['is_idol' => true, 'rating' => 64.5]);

        // Non-idol sees only client/all sections (3 seeded client sections), no idol sections
        $this->actingAs($client)
            ->get(route('guide'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Idol/Guide')
                ->where('isIdol', false)
                ->has('sections', 3)
                ->where('sections.0.audience', 'client')
                ->where('sections.2.items.0.content', fn (string $html) => str_contains($html, '45 минут') && ! str_contains($html, '{hold_minutes}'))
            );

        // Idol sees both client (3) and idol (7) sections = 10 total
        $this->actingAs($idol)
            ->get(route('guide', ['tab' => 'idol']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Idol/Guide')
                ->where('isIdol', true)
                ->where('initialTab', 'idol')
                ->has('sections', 10)
                ->where('sections.3.audience', 'idol')
                ->where('sections.3.items.0.cta_url', '/users/'.$idol->id)
                ->where('sections.9.items.0.content', fn (string $html) => str_contains($html, '2 500 ₽') && ! str_contains($html, '{payout_min}'))
            );
    }

    public function test_idol_welcome_flag_and_acknowledge_endpoint(): void
    {
        $client = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create([
            'is_idol' => true,
            'idol_welcome_shown_at' => null,
        ]);

        $this->actingAs($client)
            ->get(route('users.catalog'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('show_idol_welcome', false));

        // Shown on any verified page including /guide
        $this->actingAs($idol)
            ->get(route('guide'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('show_idol_welcome', true));

        // Client cannot acknowledge
        $this->actingAs($client)
            ->postJson(route('idol.guide.welcome-seen'))
            ->assertForbidden();

        // Impersonation must neither show nor mark DB
        $this->actingAs($idol)
            ->withSession(['impersonator_admin_id' => 1])
            ->get(route('guide'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('show_idol_welcome', false));

        $this->actingAs($idol)
            ->withSession(['impersonator_admin_id' => 1])
            ->postJson(route('idol.guide.welcome-seen'))
            ->assertOk()
            ->assertJson(['ok' => true, 'skipped' => true]);

        $this->assertNull($idol->fresh()->idol_welcome_shown_at);

        // Normal idol acknowledge (without impersonation) persists timestamp and hides modal
        $this->actingAs($idol)
            ->withSession(['impersonator_admin_id' => null])
            ->postJson(route('idol.guide.welcome-seen'))
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonMissing(['skipped' => true]);

        $firstShownAt = $idol->fresh()->idol_welcome_shown_at;
        $this->assertNotNull($firstShownAt);

        $this->actingAs($idol)
            ->get(route('guide'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('show_idol_welcome', false));

        // Idempotent repeat call
        $this->actingAs($idol)
            ->postJson(route('idol.guide.welcome-seen'))
            ->assertOk();
        $this->assertEquals($firstShownAt->timestamp, $idol->fresh()->idol_welcome_shown_at->timestamp);
    }

    public function test_admin_can_manage_faq_sections_and_items_with_audience(): void
    {
        $admin = Admin::create([
            'name' => 'Guide Admin',
            'email' => 'guide-admin@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.idol-guide.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/IdolGuide/Index')
                ->has('audienceOptions', 3)
                ->has('placeholderHints')
            );

        // Reject invalid audience
        $this->actingAs($admin, 'admin')
            ->post(route('admin.idol-guide.sections.store'), [
                'title' => 'Плохой раздел',
                'audience' => 'unknown',
            ])
            ->assertSessionHasErrors(['audience']);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.idol-guide.sections.store'), [
                'title' => 'Тестовый раздел',
                'slug' => 'test-section',
                'audience' => 'client',
                'description' => 'Короткое описание',
                'icon' => 'fa-solid fa-star',
                'is_active' => true,
            ])
            ->assertRedirect();

        $section = IdolGuideSection::where('slug', 'test-section')->firstOrFail();
        $this->assertSame('client', $section->audience);

        // Reject unsafe CTA URL
        $this->actingAs($admin, 'admin')
            ->post(route('admin.idol-guide.items.store'), [
                'section_id' => $section->id,
                'title' => 'Плохой пункт',
                'content' => '<p>text</p>',
                'cta_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors(['cta_url']);

        // Create valid item
        $this->actingAs($admin, 'admin')
            ->post(route('admin.idol-guide.items.store'), [
                'section_id' => $section->id,
                'title' => 'Хороший вопрос',
                'slug' => 'good-item',
                'content' => '<p>Привет, {idol_name}!</p>',
                'cta_label' => 'В профиль',
                'cta_url' => '{profile_url}',
                'is_active' => true,
            ])
            ->assertRedirect();

        $item = IdolGuideItem::where('slug', 'good-item')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.idol-guide.items.update', $item->id), [
                'title' => 'Обновлённый вопрос',
                'slug' => 'good-item',
                'content' => '<p>Обновлено</p>',
                'cta_label' => 'Открыть заказы',
                'cta_url' => '/orders',
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame('/orders', $item->fresh()->cta_url);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.idol-guide.items.destroy', $item->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('idol_guide_items', ['id' => $item->id]);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.idol-guide.sections.destroy', $section->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('idol_guide_sections', ['id' => $section->id]);
    }
}
