<?php

namespace Tests\Feature;

use App\Enums\DashboardWidgetType;
use App\Models\Dashboard;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnniversariesWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_work_anniversaries_in_the_next_30_days_soonest_first(): void
    {
        $this->travelTo('2027-02-10 09:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit', 'directory.view']]);
        $me = User::factory()->create(['started_on' => '2026-06-01']);
        User::factory()->create(['name' => 'Helena Brandt', 'started_on' => '2020-02-29']);
        User::factory()->create(['name' => 'Tom Achebe', 'started_on' => '2025-02-10']);
        User::factory()->create(['name' => 'Sam Okafor', 'started_on' => '2026-03-05']);
        User::factory()->create(['name' => 'Not A Year Yet', 'started_on' => '2026-03-20']);
        User::factory()->create(['name' => 'Was Last Week', 'started_on' => '2019-02-03']);

        $dashboard = Dashboard::factory()->create(['user_id' => $me->id]);
        $this->actingAs($me)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'anniversaries'])->assertSessionHasNoErrors();
        $this->assertSame(DashboardWidgetType::Anniversaries, $dashboard->widgets()->sole()->type);

        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Work anniversaries', 'Tom Achebe', '2 years', 'today', 'Helena Brandt', '7 years', 'Sun 28 Feb', 'Sam Okafor', '1 year', 'Fri 5 Mar'])
            ->assertDontSee('Not A Year Yet')->assertDontSee('Was Last Week');

        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $outsider = User::factory()->create();
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->actingAs($outsider)->post(route('dashboards.widgets.store', $own), ['type' => 'anniversaries'])
            ->assertSessionHasErrors(['type' => 'You don’t have access to the people directory.']);
    }
}
