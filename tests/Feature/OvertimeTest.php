<?php

namespace Tests\Feature;

use App\Models\OvertimeClaim;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OvertimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_claims_are_checked_and_decided_in_the_approvals_inbox(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $tom = User::factory()->withPermissions('overtime.view', 'overtime.create')->create(['name' => 'Tom Achebe']);
        $manager = User::factory()->withPermissions('overtime.view', 'overtime.create', 'overtime.approve')->create();

        $this->actingAs($tom)->post(route('overtime.store'), ['worked_on' => '2026-12-05', 'hours' => '3.5', 'rate' => '1.5', 'reason' => 'Covered the night shift'])
            ->assertSessionHas('status', 'Claimed 3.5 hours for Sat 5 Dec. It now waits for approval.');
        $this->post(route('overtime.store'), ['worked_on' => '2026-12-05', 'hours' => '1.1', 'rate' => '1.5', 'reason' => 'x'])
            ->assertSessionHasErrors(['hours' => 'Claim in quarter hours, such as 1.25 or 2.5.']);
        $this->post(route('overtime.store'), ['worked_on' => '2026-12-05', 'hours' => '13', 'rate' => '1.5', 'reason' => 'x'])
            ->assertSessionHasErrors(['hours' => 'You have already claimed 3.5 hours for that day; no more than 16 in a day.']);
        $this->post(route('overtime.store'), ['worked_on' => '2026-12-08', 'hours' => '1', 'rate' => '1.5', 'reason' => 'x'])->assertSessionHasErrors('worked_on');
        $this->post(route('overtime.store'), ['worked_on' => '2026-09-01', 'hours' => '1', 'rate' => '1.5', 'reason' => 'x'])
            ->assertSessionHasErrors(['worked_on' => 'Overtime has to be claimed within 60 days.']);
        $this->post(route('overtime.store'), ['worked_on' => '2026-12-06', 'hours' => '2', 'rate' => '2.0', 'reason' => 'Sunday delivery'])->assertSessionHasNoErrors();
        [$night, $sunday] = OvertimeClaim::orderBy('id')->get()->all();

        $this->post(route('overtime.decide', $night), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee('Covered the night shift')->assertSee('Sunday delivery');
        $this->post(route('overtime.decide', $night), ['decision' => 'approve'])->assertSessionHas('status', 'Approved Tom Achebe’s 3.5 hours on 5 Dec.');
        $this->post(route('overtime.decide', $sunday), ['decision' => 'reject'])->assertSessionHasErrors(['decision_note' => 'Say why it was rejected.']);
        $this->post(route('overtime.decide', $sunday), ['decision' => 'reject', 'decision_note' => 'Not agreed'])->assertSessionHasNoErrors();
        $this->post(route('overtime.decide', $sunday), ['decision' => 'approve'])->assertForbidden();
        $this->assertEqualsCanonicalizing(['Overtime approved: 3.5 hours on 5 Dec', 'Overtime rejected: 2 hours on 6 Dec'], $tom->notifications()->get()->pluck('data.title')->all());

        $this->get(route('overtime.totals', ['month' => '2026-12']))->assertOk()->assertSeeInOrder(['Tom Achebe', '1', '—', '3.5', '—', '3.5', '5.25']);
        $csv = $this->get(route('overtime.totals.export', ['month' => '2026-12']))->assertOk()->streamedContent();
        $rows = array_map(str_getcsv(...), array_filter(explode("\n", $csv)));
        $this->assertSame(['Tom Achebe', $tom->email, '1', '0', '3.5', '0', '3.5', '5.25'], $rows[1]);
    }

    public function test_only_the_claimant_cancels_and_only_approvers_see_totals(): void
    {
        $tom = User::factory()->withPermissions('overtime.view', 'overtime.create')->create();
        $sam = User::factory()->withPermissions('overtime.view', 'overtime.create')->create();
        $claim = OvertimeClaim::create(['user_id' => $tom->id, 'worked_on' => today(), 'hours' => 2, 'rate' => 1.5, 'reason' => 'Stock count', 'status' => 'pending']);

        $this->actingAs($sam)->post(route('overtime.cancel', $claim))->assertForbidden();
        $this->get(route('overtime.totals'))->assertForbidden();
        $this->actingAs($tom)->post(route('overtime.cancel', $claim))->assertRedirect();
        $this->assertSame('cancelled', $claim->fresh()->status);

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('overtime.index'))->assertForbidden();
    }

    public function test_a_decision_and_a_cancellation_at_the_same_moment_do_not_overwrite_each_other(): void
    {
        $tom = User::factory()->withPermissions('overtime.view', 'overtime.create')->create();
        $manager = User::factory()->withPermissions('overtime.view', 'overtime.approve')->create();
        $claim = OvertimeClaim::create(['user_id' => $tom->id, 'worked_on' => today(), 'hours' => 2, 'rate' => 1.5, 'reason' => 'Stock count', 'status' => 'pending']);

        $this->meanwhileOnceLoaded(OvertimeClaim::class, fn (OvertimeClaim $loaded) => OvertimeClaim::whereKey($loaded->id)->update(['status' => 'cancelled']));
        $this->actingAs($manager)->post(route('overtime.decide', $claim), ['decision' => 'approve'])->assertStatus(409);
        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertCount(0, $tom->notifications);

        OvertimeClaim::whereKey($claim->id)->update(['status' => 'pending']);
        $this->meanwhileOnceLoaded(OvertimeClaim::class, fn (OvertimeClaim $loaded) => OvertimeClaim::whereKey($loaded->id)->update(['status' => 'approved']));
        $this->actingAs($tom)->post(route('overtime.cancel', $claim))->assertStatus(409);
        $this->assertSame('approved', $claim->fresh()->status);
    }
}
