<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\AccessReview;
use App\Models\Building;
use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\CompanyEvent;
use App\Models\CorrectiveAction;
use App\Models\Dashboard;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\EvCharger;
use App\Models\EvChargerBooking;
use App\Models\KeyIssue;
use App\Models\OnCallWeek;
use App\Models\Parcel;
use App\Models\PolicyDocument;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\SiteKey;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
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

    public function test_my_day_adds_todays_desk_car_charger_events_on_call_card_payments_and_reviews(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view']]);
        $me = User::factory()->withPermissions('desks.book', 'fleet.book', 'ev_charging.view', 'events.view', 'on_call.view', 'card_transactions.view')->create();
        $other = User::factory()->create();

        $desk = Desk::create(['code' => 'D-12', 'building_id' => Building::factory()->create()->id, 'area' => 'Quiet zone']);
        DeskBooking::create(['desk_id' => $desk->id, 'user_id' => $me->id, 'booked_on' => '2026-12-07']);
        DeskBooking::create(['desk_id' => $desk->id, 'user_id' => $me->id, 'booked_on' => '2026-12-08']);
        VehicleBooking::create(['vehicle_id' => Vehicle::factory()->create(['registration' => 'FV21 POO', 'make_model' => 'Ford Focus'])->id, 'user_id' => $me->id, 'starts_at' => '2026-12-07 13:00', 'ends_at' => '2026-12-07 16:00', 'purpose' => 'Supplier visit']);
        EvChargerBooking::create(['ev_charger_id' => EvCharger::create(['name' => 'Bay 3', 'power_kw' => 7])->id, 'user_id' => $me->id, 'starts_at' => '2026-12-07 09:00', 'ends_at' => '2026-12-07 11:00', 'registration' => 'AB12 CDE']);
        CompanyEvent::create(['title' => 'Winter lunch', 'starts_at' => '2026-12-07 12:30', 'location' => 'Canteen'])->signups()->create(['user_id' => $me->id, 'status' => 'going']);
        CompanyEvent::create(['title' => 'Next week quiz', 'starts_at' => '2026-12-14 18:00'])->signups()->create(['user_id' => $me->id, 'status' => 'going']);
        OnCallWeek::create(['week_starting' => '2026-12-04', 'user_id' => $me->id]);
        $card = CompanyCard::create(['holder_id' => $me->id, 'name' => 'Ops card', 'last_four' => '4242', 'monthly_limit_cents' => 100000, 'is_active' => true]);
        CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => '2026-12-01', 'merchant' => 'Screwfix', 'amount_cents' => 1999, 'status' => 'unexplained']);
        CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => '2026-12-02', 'merchant' => 'Toolstation', 'amount_cents' => 999, 'status' => 'queried']);
        CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => '2026-12-03', 'merchant' => 'Wickes', 'amount_cents' => 500, 'status' => 'approved']);
        AccessReview::create(['system' => 'Payroll', 'reviewer_id' => $me->id, 'due_on' => '2026-12-01', 'repeat_every_months' => 3, 'status' => 'open']);
        AccessReview::create(['system' => 'Far off system', 'reviewer_id' => $me->id, 'due_on' => '2027-01-31', 'repeat_every_months' => 3, 'status' => 'open']);
        AccessReview::create(['system' => 'Someone else’s', 'reviewer_id' => $other->id, 'due_on' => '2026-12-08', 'repeat_every_months' => 3, 'status' => 'open']);

        $dashboard = Dashboard::factory()->create(['user_id' => $me->id]);
        $dashboard->addWidget(DashboardWidgetType::MyDay);

        $this->actingAs($me)->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Desk D-12', 'Quiet zone', '13:00–16:00 FV21 POO · Ford Focus', 'Supplier visit', '09:00–11:00 charging', 'Bay 3', '12:30 Winter lunch', 'Canteen',
                'You’re on call this week', '2 card payments to explain', 'Access review: Payroll', 'Overdue'])
            ->assertDontSee('Next week quiz')->assertDontSee('Far off system')->assertDontSee('Someone else’s');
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

    public function test_my_day_says_youre_on_call_on_the_first_day_of_the_week(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        $me = User::factory()->withPermissions('dashboards.view', 'on_call.view')->create();
        OnCallWeek::create(['week_starting' => '2026-12-07', 'user_id' => $me->id]);
        $dashboard = Dashboard::factory()->create(['user_id' => $me->id]);
        $dashboard->addWidget(DashboardWidgetType::MyDay);

        $this->actingAs($me)->get(route('dashboards.show', $dashboard))->assertOk()->assertSee('You’re on call this week');
    }
}
