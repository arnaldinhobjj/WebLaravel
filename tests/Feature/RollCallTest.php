<?php

namespace Tests\Feature;

use App\Models\ContractorVisit;
use App\Models\LeaveRequest;
use App\Models\RollCall;
use App\Models\RollCallEntry;
use App\Models\Tag;
use App\Models\User;
use App\Models\Visitor;
use App\Models\Whereabouts;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RollCallTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_roll_call_lists_everyone_who_may_be_on_site_and_is_ticked_off(): void
    {
        $this->travelTo('2026-12-10 11:00:00');
        $warden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create(['name' => 'Alex Morgan']);
        $otherWarden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create(['name' => 'Helena Brandt']);
        $home = User::factory()->create(['name' => 'Priya Natarajan']);
        $away = User::factory()->create(['name' => 'Sam Okafor']);
        Whereabouts::create(['user_id' => $warden->id, 'on_date' => '2026-12-10', 'status' => 'office']);
        Whereabouts::create(['user_id' => $otherWarden->id, 'on_date' => '2026-12-10', 'status' => 'office']);
        Whereabouts::create(['user_id' => $home->id, 'on_date' => '2026-12-10', 'status' => 'home']);
        LeaveRequest::create(['user_id' => $away->id, 'type' => 'annual', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-11', 'days' => 3, 'status' => 'approved']);
        $unset = User::factory()->create(['name' => 'Tom Achebe']);
        Visitor::create(['name' => 'Ruth Gale', 'company' => 'Acme', 'host_id' => $home->id, 'arrived_at' => now()->subHour()]);
        Visitor::create(['name' => 'Left Already', 'arrived_at' => now()->subHours(3), 'left_at' => now()->subHour()]);
        ContractorVisit::create(['company' => 'CleanCo', 'contact_name' => 'Ellie Shaw', 'headcount' => 3, 'work' => 'Kitchen', 'location' => 'Canteen', 'signed_in_at' => now()->subHours(2), 'rams_checked' => true, 'inducted' => true]);

        $this->actingAs($warden)->post(route('roll-call.store'), ['kind' => 'drill'])->assertRedirect();
        $rollCall = RollCall::sole();
        $this->assertSame([
            ['staff', 'Alex Morgan', 'In the office'], ['contractor', 'Ellie Shaw + 2', 'CleanCo, Canteen'], ['staff', 'Helena Brandt', 'In the office'],
            ['visitor', 'Ruth Gale', 'Acme, visiting Priya Natarajan'], ['staff', 'Tom Achebe', 'Hasn’t said where they are today'],
        ], $rollCall->entries->map(fn (RollCallEntry $entry): array => [$entry->kind, $entry->name, $entry->detail])->all());
        $this->assertSame(['Fire drill roll call started — Started by Alex Morgan. Open it to tick people off at the assembly point.'], $otherWarden->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->post(route('roll-call.store'), ['kind' => 'real'])->assertRedirect(route('roll-call.show', $rollCall))->assertSessionHas('status', 'A roll call is already running.');

        $this->get(route('roll-call.show', $rollCall))->assertOk()->assertSeeInOrder(['Not accounted for', '5', 'Visitors (1)', 'Ruth Gale', 'Contractors (1)', 'Ellie Shaw + 2', 'Staff (3)', 'Alex Morgan', 'Helena Brandt', 'Tom Achebe']);
        $entries = $rollCall->entries->keyBy('name');
        $this->post(route('roll-call.mark', [$rollCall, $entries['Ruth Gale']]), ['status' => 'safe'])->assertSessionHas('status', 'Ruth Gale is safe.');
        $this->post(route('roll-call.mark', [$rollCall, $entries['Tom Achebe']]), ['status' => 'absent'])->assertSessionHas('status', 'Tom Achebe isn’t on site.');
        $this->post(route('roll-call.mark', [$rollCall, $entries['Alex Morgan']]), ['status' => 'safe']);
        $this->post(route('roll-call.mark', [$rollCall, $entries['Alex Morgan']]))->assertSessionHas('status', 'Alex Morgan is back on the missing list.');
        $this->post(route('roll-call.add', $rollCall), ['name' => 'Dan the driver', 'detail' => 'Delivery'])->assertSessionHas('status', 'Added Dan the driver as safe.');

        $this->travelTo('2026-12-10 11:09:00');
        $this->post(route('roll-call.finish', $rollCall), ['notes' => 'Stairwell B door propped open.'])->assertSessionHas('status', 'Finished after 9 min with 3 not accounted for.');
        $this->post(route('roll-call.mark', [$rollCall, $entries['Alex Morgan']]), ['status' => 'safe'])->assertStatus(409);
        $this->get(route('roll-call.show', $rollCall))->assertOk()->assertSee('Finished after 9 min.')->assertDontSee('Finish roll call')
            ->assertSeeInOrder(['Safe and not on site', 'Dan the driver', 'Safe', 'Ruth Gale', 'Safe', 'Tom Achebe', 'Not on site']);
        $this->get(route('roll-call.index'))->assertOk()->assertSeeInOrder(['Thu 10 Dec 2026, 11:00', 'Fire drill', '9 min', '3 of 6', '3 missing', 'Alex Morgan'])->assertSee('Start roll call');
    }

    public function test_only_roll_call_takers_start_and_tick_off(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('roll_call.view')->create();
        $rollCall = RollCall::create(['kind' => 'drill', 'started_at' => now()]);
        $entry = $rollCall->entries()->create(['kind' => 'staff', 'name' => 'Someone']);
        $other = RollCall::create(['kind' => 'drill', 'started_at' => now()->subDay(), 'finished_at' => now()->subDay()]);

        $this->actingAs(User::factory()->create())->get(route('roll-call.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('roll-call.show', $rollCall))->assertOk()->assertDontSee('Not on site</button>', false);
        $this->post(route('roll-call.store'), ['kind' => 'drill'])->assertForbidden();
        $this->post(route('roll-call.mark', [$rollCall, $entry]), ['status' => 'safe'])->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create())
            ->post(route('roll-call.mark', [$other, $entry]), ['status' => 'safe'])->assertNotFound();
    }

    public function test_wardens_print_who_may_be_on_site_and_anyone_who_sees_a_roll_call_prints_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->travelTo('2026-12-10 11:00:00');
        $warden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create(['name' => 'Alex Morgan']);
        $viewer = User::factory()->withPermissions('roll_call.view')->create(['name' => 'Viewer Only']);
        Whereabouts::create(['user_id' => $warden->id, 'on_date' => '2026-12-10', 'status' => 'office']);
        Whereabouts::create(['user_id' => $viewer->id, 'on_date' => '2026-12-10', 'status' => 'home']);
        Visitor::create(['name' => 'Ruth Gale', 'company' => 'Acme', 'arrived_at' => now()->subHour()]);
        ContractorVisit::create(['company' => 'CleanCo', 'contact_name' => 'Ellie Shaw', 'headcount' => 1, 'work' => 'Kitchen', 'location' => 'Canteen', 'signed_in_at' => now()->subHours(2), 'rams_checked' => true, 'inducted' => true]);

        $this->actingAs($warden)->get(route('roll-call.index'))->assertSee(route('roll-call.sheet'));
        $this->get(route('roll-call.sheet'))->assertOk()
            ->assertSeeInOrder(['Who may be on site', 'Printed Thu 10 Dec 2026, 11:00', 'Visitors (1)', 'Ruth Gale', 'Acme', 'Contractors (1)', 'Ellie Shaw', 'CleanCo, Canteen', 'Staff (1)', 'Alex Morgan', 'In the office', 'Warden'])
            ->assertDontSee('Viewer Only')->assertDontSee('<th>Status</th>', false);
        $this->assertSame(0, RollCall::count());

        $rollCall = RollCall::create(['kind' => 'real', 'started_by_id' => $warden->id, 'started_at' => now()]);
        $rollCall->entries()->create(['kind' => 'staff', 'name' => 'Alex Morgan', 'status' => 'safe', 'marked_at' => now()]);
        $rollCall->entries()->create(['kind' => 'visitor', 'name' => 'Ruth Gale']);
        $rollCall->entries()->create(['kind' => 'other', 'name' => 'Dan the driver', 'status' => 'safe', 'marked_at' => now()]);

        $this->actingAs($viewer)->get(route('roll-call.index'))->assertDontSee(route('roll-call.sheet'));
        $this->get(route('roll-call.sheet'))->assertForbidden();
        $this->get(route('roll-call.show', $rollCall))->assertSee(route('roll-call.print', $rollCall));
        $this->get(route('roll-call.print', $rollCall))->assertOk()
            ->assertSeeInOrder(['Real alarm roll call', 'Started Thu 10 Dec 2026, 11:00 by Alex Morgan.', 'Visitors (1)', 'Ruth Gale', 'Staff (1)', 'Alex Morgan', 'Safe', 'Added at the assembly point (1)', 'Dan the driver', 'Safe']);
        $this->actingAs(User::factory()->create())->get(route('roll-call.print', $rollCall))->assertForbidden();
    }

    public function test_a_roll_call_finished_meanwhile_keeps_its_count_and_notes(): void
    {
        $warden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create();
        $rollCall = RollCall::create(['kind' => 'drill', 'started_by_id' => $warden->id, 'started_at' => now()->subMinutes(10)]);
        $entry = $rollCall->entries()->create(['kind' => 'other', 'name' => 'Ruth Gale']);
        // The other warden finishes it just after each request loads it.
        RollCall::retrieved(function (RollCall $loaded): void {
            RollCall::whereKey($loaded->id)->whereNull('finished_at')->toBase()->update(['finished_at' => now(), 'notes' => 'Ruth Gale not found.']);
        });

        $this->actingAs($warden)->post(route('roll-call.mark', [$rollCall, $entry]), ['status' => 'safe'])->assertStatus(409);
        RollCall::whereKey($rollCall->id)->toBase()->update(['finished_at' => null]);
        $this->post(route('roll-call.finish', $rollCall), ['notes' => 'All fine.'])->assertStatus(409);
        RollCall::whereKey($rollCall->id)->toBase()->update(['finished_at' => null]);
        $this->post(route('roll-call.add', $rollCall), ['name' => 'Dan the driver'])->assertStatus(409);

        $this->assertSame(1, $rollCall->entries()->count());
        $this->assertNull($entry->fresh()->status);
        $this->assertSame('Ruth Gale not found.', $rollCall->fresh()->notes);
    }

    public function test_two_wardens_starting_at_once_share_one_roll_call(): void
    {
        $warden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create();
        $otherWarden = User::factory()->withPermissions('roll_call.view', 'roll_call.create')->create();
        $theirs = null;
        // The other warden's roll call starts just after this one checks for one running.
        DB::connection((new RollCall)->getConnectionName())->listen(function (QueryExecuted $query) use (&$theirs, $otherWarden): void {
            if ($theirs === null && str_starts_with(strtolower(ltrim($query->sql)), 'select') && str_contains($query->sql, 'roll_calls')) {
                $theirs = false;
                $theirs = RollCall::create(['kind' => 'real', 'started_by_id' => $otherWarden->id, 'started_at' => now()]);
            }
        });

        $this->actingAs($warden)->post(route('roll-call.store'), ['kind' => 'real'])
            ->assertRedirect(route('roll-call.show', $theirs))->assertSessionHas('status', 'A roll call is already running.');
        $this->assertSame([$theirs->id], RollCall::whereNull('finished_at')->pluck('id')->all());

        $this->post(route('roll-call.finish', $theirs));
        $this->post(route('roll-call.store'), ['kind' => 'drill'])->assertRedirect();
        $this->assertSame(2, RollCall::count());
    }
}
