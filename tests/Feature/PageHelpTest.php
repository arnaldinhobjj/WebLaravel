<?php

namespace Tests\Feature;

use App\Models\KbArticle;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageHelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_person_gets_the_tour_once(): void
    {
        $newcomer = User::factory()->create();

        $this->actingAs($newcomer)->get(route('dashboard'))->assertOk()->assertSee('data-autostart', false);

        $this->post(route('tour.complete'))->assertNoContent();
        $this->assertNotNull($newcomer->fresh()->tour_completed_at);

        $this->actingAs($newcomer->fresh())->get(route('dashboard'))->assertOk()
            ->assertDontSee('data-autostart', false)
            ->assertSee('data-tour-start', false);
    }

    public function test_help_articles_show_on_the_page_they_are_for(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $reception = User::factory()->withPermissions('visitors.view', 'keys.view', 'knowledge_base.view')->create();
        KbArticle::create(['title' => 'Signing a visitor in', 'category' => 'Reception', 'body' => 'Use the kiosk.', 'is_published' => true, 'help_for' => 'visitors']);
        KbArticle::create(['title' => 'Draft visitor notes', 'category' => 'Reception', 'body' => 'Draft.', 'is_published' => false, 'help_for' => 'visitors']);

        $this->actingAs($reception)->get(route('visitors.index'))->assertOk()
            ->assertSee('Help: Visitors')->assertSee('Signing a visitor in')->assertDontSee('Draft visitor notes');
        $this->get(route('keys.index'))->assertOk()->assertSee('Help: Keys')->assertDontSee('Signing a visitor in');
    }

    public function test_an_article_can_only_be_help_for_a_real_area(): void
    {
        $writer = User::factory()->withPermissions('knowledge_base.view', 'knowledge_base.create')->create();
        $article = ['title' => 'Booking a dock', 'category' => 'Logistics', 'body' => 'Pick a slot.', 'is_published' => '1'];

        $this->actingAs($writer)->post(route('kb.store'), [...$article, 'help_for' => 'nowhere'])->assertSessionHasErrors('help_for');
        $this->post(route('kb.store'), [...$article, 'help_for' => 'docks'])->assertSessionHasNoErrors();
        $this->assertSame('docks', KbArticle::sole()->help_for);
    }
}
