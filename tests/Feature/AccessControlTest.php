<?php

namespace Tests\Feature;

use App\Models\AccessCredential;
use App\Models\Building;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->officer = User::factory()->withPermissions('access.view', 'access.create', 'access.edit', 'access.delete', 'visitors.view')->create(['name' => 'Alex Morgan']);
        $this->tom = User::factory()->create(['name' => 'Tom Achebe']);
    }

    public function test_a_badge_is_issued_for_some_buildings_and_its_number_cannot_be_given_out_twice(): void
    {
        $gatehouse = Building::factory()->create(['name' => 'Gatehouse']);

        $this->actingAs($this->officer)->post(route('access.store'), [
            'user_id' => $this->tom->id, 'kind' => 'key', 'number' => 'K-07', 'building_ids' => [$gatehouse->id], 'issued_on' => '2026-12-01', 'expires_on' => '2027-06-01',
        ])->assertSessionHas('status', 'Key K-07 issued to Tom Achebe.');

        $key = AccessCredential::sole();
        $this->assertSame(['Gatehouse', $this->officer->id], [$key->areasLabel(), $key->issued_by_id]);

        $this->post(route('access.store'), ['user_id' => $this->officer->id, 'kind' => 'key', 'number' => 'K-07', 'issued_on' => '2026-12-01'])->assertSessionHasErrors('number');
        $this->post(route('access.store'), ['user_id' => $this->officer->id, 'kind' => 'badge', 'number' => 'K-07', 'issued_on' => '2026-12-01'])->assertSessionDoesntHaveErrors();

        $this->post(route('access.close', $key), ['outcome' => 'returned'])->assertSessionHas('status', 'Key K-07 returned.');
        $this->assertSame('returned', $key->fresh()->state());
        $this->post(route('access.store'), ['user_id' => $this->officer->id, 'kind' => 'key', 'number' => 'K-07', 'issued_on' => '2026-12-04', 'all_buildings' => 1])->assertSessionDoesntHaveErrors();
        $this->assertSame('Every building', AccessCredential::latest('id')->first()->areasLabel());
    }

    public function test_the_tabs_sort_running_out_expired_and_closed_ones(): void
    {
        AccessCredential::factory()->create(['number' => 'B-1', 'user_id' => $this->tom->id]);
        AccessCredential::factory()->create(['number' => 'B-2', 'expires_on' => '2026-12-20', 'user_id' => $this->tom->id]);
        AccessCredential::factory()->create(['number' => 'B-3', 'expires_on' => '2026-11-30', 'user_id' => $this->tom->id]);
        AccessCredential::factory()->create(['number' => 'B-4', 'lost_on' => '2026-12-02', 'user_id' => $this->tom->id]);
        Visitor::factory()->create(['name' => 'Ivan Petrov', 'badge' => 'V-12', 'arrived_at' => now()->subHour()]);

        $this->actingAs($this->officer)->get(route('access.index'))
            ->assertSee('1 expired and not returned.')
            ->assertSee('B-1')->assertSee('B-2')->assertDontSee('B-3')->assertDontSee('B-4')
            ->assertSee('Visitor badges out')->assertSee('V-12');
        $this->get(route('access.index', ['tab' => 'expiring']))->assertSee('B-2')->assertSee('Runs out 20 Dec 2026')->assertDontSee('B-1');
        $this->get(route('access.index', ['tab' => 'collect']))->assertSee('B-3')->assertDontSee('B-2');
        $this->get(route('access.index', ['tab' => 'closed']))->assertSee('Lost 2 Dec 2026');
        $this->get(route('access.index', ['q' => 'achebe']))->assertSee('B-1');
    }

    public function test_people_see_their_own_badges_but_not_the_register(): void
    {
        AccessCredential::factory()->create(['number' => 'B-77', 'user_id' => $this->tom->id]);
        $credential = AccessCredential::factory()->create(['number' => 'B-78', 'user_id' => $this->officer->id]);

        $this->actingAs($this->tom)->get(route('directory.show', $this->tom))->assertSee('Badges and keys')->assertSee('B-77');
        $this->get(route('directory.show', $this->officer))->assertDontSee('B-78');
        $this->get(route('access.index'))->assertForbidden();
        $this->post(route('access.close', $credential), ['outcome' => 'lost'])->assertForbidden();

        $this->actingAs($this->officer)->get(route('directory.show', $this->tom))->assertSee('B-77')->assertSee('Issue a badge or key');
    }
}
