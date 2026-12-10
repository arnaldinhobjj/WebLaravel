<?php

namespace Tests\Feature;

use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterestTest extends TestCase
{
    use RefreshDatabase;

    public function test_interests_are_declared_reviewed_by_someone_else_ended_and_confirmed_yearly(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $sam = User::factory()->withPermissions('interests.view', 'interests.create', 'purchase_orders.view')->create(['name' => 'Sam Okafor']);
        $hr = User::factory()->withPermissions('interests.view', 'interests.create', 'interests.manage')->create(['name' => 'Helena Brandt']);
        $other = User::factory()->withPermissions('interests.view')->create(['name' => 'Tom Achebe']);
        InterestConfirmation::create(['user_id' => $other->id, 'confirmed_on' => '2025-12-01', 'nothing_to_declare' => true]);

        $this->actingAs($sam)->post(route('interests.store'), ['kind' => 'family', 'party' => 'Nordic Fixings', 'details' => '', 'started_on' => '2027-01-01'])->assertSessionHasErrors(['details', 'started_on']);
        $this->post(route('interests.store'), ['kind' => 'family', 'party' => 'Nordic Fixings', 'supplier_id' => $supplier->id, 'details' => 'My brother is their sales manager.', 'started_on' => '2024-03-01'])
            ->assertSessionHas('status', 'Declared. A manager will review it and tell you if anything needs to change.');
        $declaration = InterestDeclaration::firstOrFail();
        $this->assertSame(1, $hr->notifications()->count());

        $order = PurchaseOrder::factory()->submitted()->create(['supplier_id' => $supplier->id, 'requested_by_id' => $hr->id]);
        $this->get(route('purchase-orders.show', $order))->assertOk()->assertSee('You’ve declared an interest in Nordic Fixings (family or close friend there).');

        $this->get(route('interests.index'))->assertOk()->assertDontSee('Not confirmed')->assertSeeInOrder(['Yours to review', '1', 'You last confirmed', 'Never', 'Nordic Fixings', 'My brother is their sales manager.', 'To review'])
            ->assertSee('My declarations are up to date')->assertDontSee('I have nothing to declare');
        $this->post(route('interests.review', $declaration), ['review_note' => 'Fine'])->assertForbidden();
        $this->post(route('interests.confirm'), ['nothing_to_declare' => '1'])->assertSessionHasErrorsIn('confirm', 'confirm');
        $this->post(route('interests.confirm'))->assertSessionHas('status', 'Thanks. Recorded that your declarations are up to date.');
        $this->post(route('interests.confirm'));
        $this->assertSame(1, InterestConfirmation::where('user_id', $sam->id)->count());

        $this->actingAs($other)->post(route('interests.end', $declaration), ['ended_on' => '2026-12-01'])->assertNotFound();

        $this->actingAs($hr)->get(route('interests.index'))->assertOk()->assertSeeInOrder(['To review', '1', 'Not confirmed in the last year', '2', 'Sam Okafor', 'Nordic Fixings']);
        $this->get(route('interests.index', ['tab' => 'unconfirmed']))->assertOk()->assertSeeInOrder(['Helena Brandt', 'never', 'Tom Achebe', '1 Dec 2025'])->assertDontSee('Sam Okafor');
        $this->post(route('interests.review', $declaration), ['review_note' => ''])->assertSessionHasErrorsIn("review{$declaration->id}", 'review_note');
        $this->post(route('interests.review', $declaration), ['review_note' => 'Kept out of decisions on Nordic Fixings orders.'])->assertSessionHas('status', 'Reviewed. Sam Okafor has been told.');
        $this->post(route('interests.review', $declaration), ['review_note' => 'Again'])->assertStatus(409);
        $this->assertSame('Reviewed: your interest in Nordic Fixings', $sam->notifications()->first()->data['title']);

        $this->actingAs($sam)->post(route('interests.end', $declaration), ['ended_on' => '2024-01-01'])->assertSessionHasErrorsIn("end{$declaration->id}", 'ended_on');
        $this->post(route('interests.end', $declaration), ['ended_on' => '2026-12-09'])->assertSessionHas('status', 'Marked the interest in Nordic Fixings as ended.');
        $this->post(route('interests.end', $declaration), ['ended_on' => '2026-12-09'])->assertStatus(409);
        $this->get(route('purchase-orders.show', $order))->assertOk()->assertDontSee('You’ve declared an interest');
        $this->get(route('interests.index'))->assertSee('Ended 9 Dec 2026')->assertSee('Kept out of decisions on Nordic Fixings orders.')->assertSee('I have nothing to declare');
        $this->post(route('interests.confirm'), ['nothing_to_declare' => '1'])->assertSessionHas('status', 'Thanks. Recorded that you have nothing to declare.');
        $this->assertTrue(InterestConfirmation::where('user_id', $sam->id)->sole()->nothing_to_declare);

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->withPermissions('interests.view')->create())->post(route('interests.store'), ['kind' => 'other', 'party' => 'X', 'details' => 'Y'])->assertForbidden();
    }
}
