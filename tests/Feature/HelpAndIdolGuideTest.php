<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpAndIdolGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_help_page_and_sitemap_work_for_guests(): void
    {
        $this->seed(\Database\Seeders\HelpCenterSeeder::class);

        $this->get(route('help.index'))->assertOk();
        $this->getJson(route('help.data'))->assertOk()->assertJsonStructure(['categories']);
        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee('/help', false);
    }

    public function test_idol_guide_requires_idol_role(): void
    {
        $client = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create(['is_idol' => true]);

        $this->actingAs($client)->get(route('idol.guide'))->assertForbidden();
        $this->actingAs($idol)->get(route('idol.guide'))->assertOk();
    }
}
