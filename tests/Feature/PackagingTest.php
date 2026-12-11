<?php

namespace Tests\Feature;

use App\Models\PackagingMovement;
use App\Models\PackagingType;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_movements_add_up_to_a_balance_with_each_supplier_whatever_the_spelling(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $pallet = PackagingType::create(['name' => 'CHEP pallet', 'deposit_cents' => 800]);
        $cage = PackagingType::create(['name' => 'Roll cage', 'deposit_cents' => 9500]);
        $drum = PackagingType::create(['name' => 'Wooden drum', 'is_active' => false]);
        $stores = User::factory()->withPermissions('packaging.view', 'packaging.create')->create();
        $movement = fn (PackagingType $type, string $counterparty, string $direction, int $quantity, string $on = '2026-12-09'): array => ['packaging_type_id' => $type->id, 'counterparty' => $counterparty, 'direction' => $direction, 'quantity' => $quantity, 'moved_on' => $on];

        $this->actingAs($stores)->post(route('packaging.store'), $movement($pallet, 'Nordic Fixings', 'in', 6))
            ->assertSessionHas('status', 'Received 6 × CHEP pallet, from Nordic Fixings.');
        $this->post(route('packaging.store'), $movement($pallet, '  nordic   fixings ', 'out', 4))
            ->assertSessionHas('status', 'Sent back 4 × CHEP pallet, to Nordic Fixings.');
        $this->post(route('packaging.store'), $movement($cage, 'Palletways', 'out', 2, '2026-09-20'));
        $this->post(route('packaging.store'), $movement($pallet, 'Palletways', 'in', 3));
        $this->post(route('packaging.store'), $movement($pallet, 'Palletways', 'out', 3));

        $this->post(route('packaging.store'), $movement($drum, 'Nordic Fixings', 'in', 1))->assertSessionHasErrorsIn('movement', ['packaging_type_id' => 'Pick a kind of packaging that’s still in use.']);
        $this->post(route('packaging.store'), $movement($pallet, 'Nordic Fixings', 'in', 1, '2026-12-11'))->assertSessionHasErrorsIn('movement', ['moved_on' => 'It can’t move in the future.']);
        $this->post(route('packaging.store'), $movement($pallet, 'Nordic Fixings', 'in', 0))->assertSessionHasErrorsIn('movement', ['quantity']);
        $this->assertSame(5, PackagingMovement::count());
        $this->assertSame(['Nordic Fixings'], PackagingMovement::where('direction', 'out')->where('packaging_type_id', $pallet->id)->where('quantity', 4)->pluck('counterparty')->all());

        $this->assertSame(
            [['Nordic Fixings', 'CHEP pallet', 2, false, 1600], ['Palletways', 'Roll cage', -2, true, 19000]],
            PackagingMovement::balances()->map(fn (array $row): array => [$row['counterparty'], $row['type']->name, $row['balance'], $row['idle'], $row['deposit_cents']])->all(),
        );
        $this->get(route('packaging.index'))->assertOk()
            ->assertSeeInOrder(['We hold of theirs', '2', 'They hold of ours', '2 · £190.00', 'Not moved in 60 days', '1'])
            ->assertSeeInOrder(['Nordic Fixings', 'CHEP pallet', 'We hold 2 of theirs', 'Palletways', 'Roll cage', 'They hold 2 of ours', '£190.00', '20 Sep 2026', 'over 60 days'])
            ->assertSee('Record a movement')->assertDontSee('Kinds of packaging');
    }

    public function test_kinds_of_packaging_are_kept_by_those_who_may_edit(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('packaging.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('packaging.view')->create())->get(route('packaging.index'))->assertOk()->assertDontSee('Record a movement');
        $this->post(route('packaging.store'), [])->assertForbidden();
        $this->post(route('packaging.types.store'), ['name' => 'Euro crate'])->assertForbidden();

        $this->actingAs(User::factory()->withPermissions('packaging.view', 'packaging.edit')->create());
        $this->post(route('packaging.types.store'), ['name' => 'Euro crate', 'deposit' => '3.5'])->assertSessionHas('status', 'Added Euro crate.');
        $this->post(route('packaging.types.store'), ['name' => 'Euro crate'])->assertSessionHasErrorsIn('type', ['name' => 'There’s already a kind of packaging with that name.']);
        $this->post(route('packaging.types.store'), ['name' => 'Drum', 'deposit' => '£5'])->assertSessionHasErrorsIn('type', ['deposit' => 'Give the deposit in pounds, e.g. 12 or 12.50.']);
        $crate = PackagingType::sole();
        $this->assertSame(350, $crate->deposit_cents);

        $this->post(route('packaging.types.toggle', $crate))->assertSessionHas('status', 'Euro crate is no longer offered.');
        $this->assertFalse($crate->refresh()->is_active);
        $this->get(route('packaging.index'))->assertSeeInOrder(['Kinds of packaging', 'Euro crate', '£3.50 deposit', 'Use again']);
    }
}
