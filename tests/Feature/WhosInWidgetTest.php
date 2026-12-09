<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\Dashboard;
use App\Models\Tag;
use App\Models\User;
use App\Models\Whereabouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhosInWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_whos_in_summarises_todays_board_for_people_who_can_see_it(): void
    {
        $this->travelTo('2026-12-09 08:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit', 'whereabouts.view']]);
        $priya = User::factory()->withPermissions('dashboards.share')->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $helena = User::factory()->create(['name' => 'Helena Brandt']);
        Whereabouts::create(['user_id' => $priya->id, 'on_date' => '2026-12-09', 'status' => 'office']);
        Whereabouts::create(['user_id' => $tom->id, 'on_date' => '2026-12-09', 'status' => 'office']);
        Whereabouts::create(['user_id' => $helena->id, 'on_date' => '2026-12-09', 'status' => 'home']);
        Whereabouts::create(['user_id' => $helena->id, 'on_date' => '2026-12-10', 'status' => 'office']);

        $dashboard = Dashboard::factory()->create(['user_id' => $priya->id, 'visibility' => DashboardVisibility::Shared]);
        $this->actingAs($priya)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'whos_in'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(DashboardWidgetType::WhosIn, $dashboard->widgets()->sole()->type);

        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Who’s in', 'Wednesday 9 December · 3 people', '2', 'In the office', '1', 'Working from home'])
            ->assertSeeText('In: Priya Natarajan, Tom Achebe')->assertDontSee('Not set');

        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSee('You don’t have access to the in/out board.')->assertDontSee('Tom Achebe');
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->post(route('dashboards.widgets.store', $own), ['type' => 'whos_in'])->assertSessionHasErrors(['type' => 'You don’t have access to the in/out board.']);
    }
}
