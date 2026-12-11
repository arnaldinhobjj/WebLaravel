<?php

namespace Tests\Feature;

use App\Models\EvacuationPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvacuationPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_plan_is_seen_only_by_its_person_their_buddies_and_wardens(): void
    {
        $helena = User::factory()->create(['name' => 'Helena Brandt']);
        $buddy = User::factory()->create(['name' => 'Tom Achebe']);
        $colleague = User::factory()->create();
        $warden = User::factory()->withPermissions('peeps.view', 'peeps.view_all')->create();
        $plan = EvacuationPlan::create(['user_id' => $helena->id, 'needs' => ['mobility'], 'route' => 'Refuge at stair 2 with her buddies', 'reviewed_on' => today()]);
        $plan->buddies()->sync([$buddy->id]);

        foreach ([$helena, $buddy, $warden] as $allowed) {
            $this->actingAs($allowed)->get(route('peeps.show', $plan))->assertOk()->assertSee('Refuge at stair 2 with her buddies');
            $this->get(route('peeps.index'))->assertOk()->assertSee('Helena Brandt');
        }

        $this->actingAs($colleague)->get(route('peeps.show', $plan))->assertNotFound();
        $this->get(route('peeps.index'))->assertOk()
            ->assertDontSee('Helena Brandt')
            ->assertSee('You don’t have a plan, and you aren’t a buddy for anyone.');

        // Only the person agrees their own plan.
        $this->actingAs($buddy)->post(route('peeps.agree', $plan))->assertForbidden();
        $this->actingAs($helena)->get(route('peeps.show', $plan))->assertSee('name="version" value="'.$plan->agreementVersion().'"', false);
        $this->post(route('peeps.agree', $plan), ['version' => $plan->agreementVersion()])->assertSessionHas('status', 'Thanks. Your plan is agreed.');
        $this->assertNotNull($plan->refresh()->agreed_at);
    }

    public function test_a_plan_changed_after_the_person_opened_it_is_not_agreed_unread(): void
    {
        $helena = User::factory()->create();
        $tom = User::factory()->create();
        $plan = EvacuationPlan::create(['user_id' => $helena->id, 'needs' => ['mobility'], 'route' => 'Refuge at stair 2 with her buddies', 'reviewed_on' => today()]);
        $plan->buddies()->sync([$tom->id]);
        $editor = User::factory()->withPermissions('peeps.view', 'peeps.view_all', 'peeps.edit')->create();
        $read = $plan->agreementVersion();

        // A new route, then only a different buddy: each is a plan she hasn't read.
        $this->actingAs($editor)->put(route('peeps.update', $plan), ['needs' => ['mobility'], 'route' => 'Evac chair down stair 1', 'buddies' => [$tom->id]])->assertSessionHas('status');
        $this->actingAs($helena)->post(route('peeps.agree', $plan), ['version' => $read])->assertStatus(409);
        $read = $plan->refresh()->agreementVersion();
        $this->actingAs($editor)->put(route('peeps.update', $plan), ['needs' => ['mobility'], 'route' => 'Evac chair down stair 1', 'buddies' => [$editor->id]])->assertSessionHas('status');
        $this->actingAs($helena)->post(route('peeps.agree', $plan), ['version' => $read])->assertStatus(409);
        $this->assertNull($plan->refresh()->agreed_at);

        $this->post(route('peeps.agree', $plan), ['version' => $plan->agreementVersion()])->assertSessionHas('status', 'Thanks. Your plan is agreed.');
    }

    public function test_writing_and_reviewing_a_plan(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $buddy = User::factory()->create();
        $this->actingAs(User::factory()->withPermissions('peeps.view', 'peeps.view_all', 'peeps.edit')->create());

        $this->get(route('peeps.create', ['user_id' => $sam->id]))->assertOk()->assertSee('Evacuation plan for Sam Okafor');
        $this->post(route('peeps.store'), ['user_id' => $sam->id, 'buddies' => [$sam->id]])
            ->assertSessionHasErrors(['needs' => 'Tick what they need help with.', 'route' => 'Say how they get out: the route, any refuge, and who does what.', 'buddies.0' => 'Someone can’t be their own buddy.'], errorBag: 'plan');

        $this->post(route('peeps.store'), [
            'user_id' => $sam->id, 'needs' => ['mobility'], 'temporary_until' => '2027-01-14',
            'route' => 'Ground-floor office fire door, with a buddy', 'buddies' => [$buddy->id],
        ])->assertSessionHas('status', 'Plan saved. Go through it with Sam Okafor so they can agree it.');
        $plan = EvacuationPlan::sole();
        $this->assertSame([$buddy->id], $plan->buddies->pluck('id')->all());
        $this->assertSame('ok', $plan->status());
        $this->post(route('peeps.store'), ['user_id' => $sam->id, 'needs' => ['mobility'], 'route' => 'Again'])
            ->assertSessionHasErrors(['user_id' => 'They already have a plan.']);

        // A temporary plan ends; reviewing it asks the person to agree again.
        $plan->update(['agreed_at' => now()]);
        $this->travelTo('2027-01-15 10:00:00');
        $this->assertSame('ended', $plan->refresh()->status());
        $this->put(route('peeps.update', $plan), ['needs' => ['mobility'], 'route' => 'Stays on the ground floor; any fire door', 'buddies' => []])
            ->assertSessionHas('status', 'Plan reviewed. Sam Okafor needs to agree it again.');
        $plan->refresh();
        $this->assertNull($plan->agreed_at);
        $this->assertNull($plan->temporary_until);
        $this->assertSame('2027-01-15', $plan->reviewed_on->toDateString());
        $this->assertSame(0, $plan->buddies()->count());

        $this->travelTo('2028-01-16 10:00:00');
        $this->assertSame('overdue', $plan->refresh()->status());
    }
}
