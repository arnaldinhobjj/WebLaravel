<?php

namespace Tests\Feature;

use App\Models\SiteKey;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeyRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_copies_are_given_out_until_none_are_left_and_handed_back(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $guard = User::factory()->withPermissions('keys.view', 'keys.create', 'keys.edit', 'keys.delete')->create(['name' => 'Derek Lamar']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($guard)->post(route('keys.store'), ['code' => 'k-014', 'opens' => 'Plant room', 'copies' => 2])->assertSessionHas('status', 'Added K-014.');
        $plant = SiteKey::sole();
        $this->post(route('keys.store'), ['code' => 'K-014', 'opens' => 'Twin', 'copies' => 1])->assertSessionHasErrors('code');

        $this->post(route('keys.issue', $plant), ['user_id' => $tom->id, 'due_back_on' => '2026-12-06'])->assertSessionHasErrors('due_back_on');
        $this->post(route('keys.issue', $plant), ['user_id' => $tom->id, 'due_back_on' => '2026-12-08', 'purpose' => 'Pump repair'])->assertSessionHas('status', 'Gave K-014 to Tom Achebe.');
        $this->post(route('keys.issue', $plant), ['user_id' => $sam->id])->assertSessionHasNoErrors();
        $this->post(route('keys.issue', $plant), ['user_id' => $guard->id])->assertSessionHasErrors(['user_id' => 'All 2 copies of K-014 are out.']);
        $this->put(route('keys.update', $plant), ['code' => 'K-014', 'opens' => 'Plant room', 'copies' => 1])->assertSessionHasErrors(['copies' => '2 copies are out, so there are at least 2.']);
        $this->delete(route('keys.destroy', $plant))->assertSessionHas('status', 'K-014 is still out. Take every copy back first.');

        $this->travelTo('2026-12-09 10:00:00');
        $this->get(route('keys.index', ['tab' => 'overdue']))->assertSee('K-014')->assertSee('Overdue 8 Dec');
        $this->get(route('keys.index', ['q' => 'okafor']))->assertSee('K-014');

        $tomsCopy = $plant->out()->where('user_id', $tom->id)->sole();
        $this->actingAs($guard)->post(route('keys.return', [$plant, $tomsCopy]))->assertSessionHas('status', 'K-014 is back from Tom Achebe.');
        $this->get(route('keys.index', ['tab' => 'overdue']))->assertDontSee(route('keys.show', $plant));
        $this->get(route('keys.show', $plant))->assertSeeInOrder(['Out now', 'Sam Okafor', 'History', 'Tom Achebe', 'Pump repair']);
        $this->assertSame(1, $plant->fresh()->available());

        $other = SiteKey::factory()->create();
        $this->post(route('keys.return', [$other, $tomsCopy]))->assertNotFound();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($tom)->get(route('keys.index'))->assertForbidden();
        $viewer = User::factory()->withPermissions('keys.view')->create();
        $this->actingAs($viewer)->get(route('keys.index', ['tab' => 'mine']))->assertOk()->assertDontSee('K-014');
        $this->post(route('keys.issue', $plant), ['user_id' => $viewer->id])->assertForbidden();
    }
}
