<?php

namespace Tests\Feature;

use App\Models\Locker;
use App\Models\LockerBank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LockerTest extends TestCase
{
    use RefreshDatabase;

    public function test_lockers_are_given_out_one_per_person_and_handed_back(): void
    {
        $manager = User::factory()->withPermissions('lockers.view', 'lockers.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($manager)->post(route('lockers.banks.store'), ['name' => 'Changing room B', 'location' => 'Warehouse B', 'prefix' => 'b', 'count' => 3])
            ->assertSessionHas('status', 'Added Changing room B with 3 lockers.');
        $this->post(route('lockers.banks.store'), ['name' => 'Changing room B', 'location' => 'x', 'prefix' => 'B-', 'count' => 3])->assertSessionHasErrors(['name', 'prefix']);
        $bank = LockerBank::sole();
        [$first, $second, $third] = $bank->lockers()->get()->all();
        $this->assertSame('B-1', $first->label());

        $this->post(route('lockers.assign', $first), ['user_id' => $tom->id])->assertSessionHas('status', 'Gave locker B-1 to Tom Achebe.');
        $this->post(route('lockers.assign', $second), ['user_id' => $tom->id])->assertSessionHasErrors(['user_id' => 'They already have locker B-1. Release it first.']);
        $this->post(route('lockers.assign', $first), ['user_id' => $manager->id])->assertStatus(422);

        $this->post(route('lockers.repair', $third))->assertSessionHasErrors(['note' => 'Say what is wrong with it.']);
        $this->post(route('lockers.repair', $third), ['note' => 'Hinge broken'])->assertSessionHasNoErrors();
        $this->post(route('lockers.assign', $third), ['user_id' => $manager->id])->assertStatus(422);
        $this->post(route('lockers.repair', $first), ['note' => 'x'])->assertStatus(422);

        $this->get(route('lockers.index'))->assertOk()->assertSeeInOrder(['Changing room B', '3', '1', '1', '1 out of order']);
        $this->get(route('lockers.index', ['q' => 'achebe']))->assertOk()->assertSee('B-1');
        $this->get(route('lockers.show', $bank))->assertOk()->assertSeeInOrder(['B-1', 'Tom Achebe', 'B-2', 'Free', 'B-3', 'Out of order', 'Hinge broken']);

        $this->delete(route('lockers.banks.destroy', $bank))->assertStatus(422);
        $this->post(route('lockers.release', $first))->assertSessionHas('status', 'Locker B-1 is free (Tom Achebe handed it back).');
        $this->post(route('lockers.assign', $second), ['user_id' => $tom->id])->assertSessionHasNoErrors();
        $this->post(route('lockers.repair', $third))->assertSessionHas('status', 'Locker B-3 is working again.');
        $this->assertTrue($third->fresh()->isFree());

        $this->post(route('lockers.release', $second));
        $this->delete(route('lockers.banks.destroy', $bank))->assertSessionHas('status', 'Removed Changing room B.');
        $this->assertSame(0, Locker::count());
    }

    public function test_only_locker_managers_can_give_lockers_out(): void
    {
        $viewer = User::factory()->withPermissions('lockers.view')->create();
        $bank = LockerBank::create(['name' => 'Gatehouse', 'location' => 'Gatehouse', 'prefix' => 'G']);
        $locker = Locker::create(['locker_bank_id' => $bank->id, 'number' => 1]);

        $this->actingAs($viewer)->get(route('lockers.show', $bank))->assertOk()->assertDontSee('Give locker');
        $this->post(route('lockers.assign', $locker), ['user_id' => $viewer->id])->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('lockers.index'))->assertForbidden();
    }
}
