<?php

namespace Tests\Feature;

use App\Enums\DashboardWidgetType;
use App\Enums\WidgetScope;
use App\Models\Dashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WCAG 2.2 AA fixes that live in the page markup.
 */
class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_offer_a_skip_link_and_widgets_move_without_dragging(): void
    {
        $me = User::factory()->withPermissions('dashboards.view', 'dashboards.create', 'dashboards.edit')->create();
        $dashboard = Dashboard::factory()->for($me, 'owner')->create();
        $dashboard->addWidget(DashboardWidgetType::TicketSummary, WidgetScope::Everyone);

        $this->actingAs($me)->get(route('dashboards.edit', $dashboard))->assertOk()
            ->assertSee('<a href="#content" class="skip-link">Skip to main content</a>', false)
            ->assertSee('<main class="content" id="content" tabindex="-1">', false)
            ->assertSee('role="combobox"', false)
            ->assertSee('data-move-widget="-1"', false)
            ->assertSee('data-move-widget="1"', false);
    }
}
