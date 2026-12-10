<?php

namespace Tests\Feature;

use App\Models\AsbestosItem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AsbestosTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_register_tracks_condition_and_reinspections(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $facilities = User::factory()->withPermissions('asbestos.view', 'asbestos.edit')->create();
        $fields = ['material' => 'Vinyl floor tiles', 'location' => 'Canteen', 'identified' => 'presumed', 'condition' => 'good', 'risk' => 'low', 'reinspect_months' => 12];

        $this->actingAs($facilities)->post(route('asbestos.store'), ['reference' => ' acm-001 '] + $fields)->assertSessionHasNoErrors();
        $tiles = AsbestosItem::sole();
        $this->assertSame('ACM-001', $tiles->reference);
        $this->post(route('asbestos.store'), ['reference' => 'ACM-001'] + $fields)->assertSessionHasErrors(['reference' => 'There is already an item with that reference.'], errorBag: 'item');

        // New and in good order: next look a year after it went on the register.
        $this->assertSame('ok', $tiles->status());
        $this->assertSame('2027-12-09', $tiles->nextDueOn()->toDateString());

        $lagging = AsbestosItem::create(['reference' => 'ACM-002', 'material' => 'Pipe lagging', 'location' => 'Plant room', 'identified' => 'confirmed', 'condition' => 'fair', 'risk' => 'high', 'reinspect_months' => 6]);
        $lagging->forceFill(['created_at' => '2026-05-01 10:00:00'])->save();
        $this->assertSame('overdue', $lagging->fresh()->status());

        $this->post(route('asbestos.inspections.store', $lagging), ['inspected_on' => '2026-12-08', 'condition' => 'damaged', 'inspected_by' => 'Northgate Surveys'])
            ->assertSessionHasErrors(['note' => 'Say what’s wrong and what is being done.'], errorBag: 'inspection');
        $this->post(route('asbestos.inspections.store', $lagging), ['inspected_on' => '2026-12-08', 'condition' => 'damaged', 'inspected_by' => 'Northgate Surveys', 'note' => 'Torn near the valve; area taped off.'])
            ->assertSessionHas('status', 'ACM-002 is in damaged condition. Keep people away and get a licensed contractor to look at it.');
        $this->assertSame('damaged', $lagging->fresh()->status());

        $this->get(route('asbestos.index'))->assertOk()->assertSeeInOrder(['Poor or damaged', '1', 'ACM-002', 'Pipe lagging', 'High risk', 'Damaged · act now'])->assertDontSee('ACM-001');
        $this->get(route('asbestos.index', ['tab' => 'all', 'q' => 'tiles']))->assertSee('ACM-001')->assertDontSee('ACM-002');

        $this->post(route('asbestos.remove', $lagging), ['removed_on' => '2026-12-09'])->assertSessionHas('status', 'ACM-002 marked as removed.');
        $this->assertSame('removed', $lagging->fresh()->status());
        $this->post(route('asbestos.inspections.store', $lagging), ['inspected_on' => '2026-12-09', 'condition' => 'good', 'inspected_by' => 'Me'])->assertStatus(422);
        $this->get(route('asbestos.index', ['tab' => 'removed']))->assertSee('Removed 9 Dec 2026');

        // Everyone can read the register; only editors change it.
        $anyone = User::factory()->create();
        $this->actingAs($anyone)->get(route('asbestos.show', $tiles))->assertOk()->assertSee('Vinyl floor tiles')->assertDontSee('Record an inspection');
        $this->post(route('asbestos.store'), ['reference' => 'ACM-009'] + $fields)->assertForbidden();
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('asbestos.index'))->assertForbidden();
    }
}
