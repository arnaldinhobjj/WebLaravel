<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\CorrectiveAction;
use App\Models\Dashboard;
use App\Models\KeyIssue;
use App\Models\Parcel;
use App\Models\PolicyDocument;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\SiteKey;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyDayWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_day_shows_the_viewers_own_shift_bookings_actions_keys_and_policies(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        $me = User::factory()->withPermissions('dashboards.view', 'shifts.view', 'rooms.view', 'policies.view')->create();
        $other = User::factory()->create();

        Shift::create(['user_id' => $me->id, 'starts_at' => '2026-12-07 06:00:00', 'ends_at' => '2026-12-07 14:00:00', 'position' => 'Gatehouse']);
        Shift::create(['user_id' => $other->id, 'starts_at' => '2026-12-07 14:00:00', 'ends_at' => '2026-12-07 22:00:00', 'position' => 'Night cover']);
        RoomBooking::create(['room_id' => Room::factory()->create(['name' => 'Board room'])->id, 'user_id' => $me->id, 'title' => 'Weekly safety meeting', 'starts_at' => '2026-12-07 10:00:00', 'ends_at' => '2026-12-07 11:00:00']);
        CorrectiveAction::factory()->create(['owner_id' => $me->id, 'title' => 'Fit a guard to the saw', 'due_on' => '2026-12-05']);
        CorrectiveAction::factory()->create(['owner_id' => $me->id, 'title' => 'Far off action', 'due_on' => '2027-02-01']);
        KeyIssue::create(['site_key_id' => SiteKey::factory()->create(['code' => 'K-7', 'opens' => 'Plant room'])->id, 'user_id' => $me->id, 'due_back_on' => '2026-12-07']);
        Parcel::create(['user_id' => $me->id, 'size' => 'small', 'sender' => 'Screwfix', 'received_at' => now()]);
        Parcel::create(['user_id' => $me->id, 'size' => 'letter', 'sender' => 'NatWest', 'received_at' => now(), 'collected_at' => now(), 'collected_by' => 'Me']);
        $policy = new PolicyDocument(['title' => 'Lone working']);
        $policy->publish('Check in every 2 hours.', null, $other);

        $dashboard = Dashboard::factory()->create(['user_id' => $other->id, 'visibility' => DashboardVisibility::Shared]);
        $dashboard->addWidget(DashboardWidgetType::MyDay);

        $this->actingAs($me)->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Monday 7 December', 'Shift 06:00–14:00', 'Gatehouse', '10:00 Weekly safety meeting', 'Fit a guard to the saw', 'Overdue', 'K-7', 'Back today', 'Small parcel from Screwfix', 'Lone working'])->assertDontSee('NatWest')
            ->assertDontSee('Night cover')->assertDontSee('Far off action');

        Tag::everyone()->update(['permissions' => ['dashboards.view']]);
        $this->actingAs($other)->get(route('dashboards.show', $dashboard))->assertOk()->assertSee('Nothing on your list today.');
    }

    public function test_anyone_can_add_my_day_and_new_personal_dashboards_start_with_it(): void
    {
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $me = User::factory()->create();

        $this->actingAs($me)->post(route('dashboards.store'), ['name' => 'Mine', 'visibility' => 'personal'])->assertRedirect();
        $dashboard = Dashboard::where('name', 'Mine')->sole();
        $this->assertSame(DashboardWidgetType::MyDay, $dashboard->widgets()->orderBy('position')->first()->type);

        $this->post(route('dashboards.widgets.store', $dashboard), ['type' => 'my_day'])->assertSessionHasNoErrors();
        $this->post(route('dashboards.widgets.store', $dashboard), ['type' => 'ticket_queue'])->assertSessionHasErrors('type');
        $widget = $dashboard->widgets()->where('type', 'my_day')->firstOrFail();
        $this->patch(route('dashboards.widgets.update', [$dashboard, $widget]), ['title' => 'Today', 'size' => 'wide'])->assertSessionHasNoErrors();
        $this->assertSame('Today', $widget->fresh()->title);
        $this->get(route('dashboards.edit', $dashboard))->assertOk()->assertSee('Everyone who opens the dashboard sees their own day here.');
    }
}
