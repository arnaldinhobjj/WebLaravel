<?php

namespace Tests\Feature;

use App\Models\Gift;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class GiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_small_gifts_are_noted_and_bigger_ones_are_decided_by_another_manager_and_given_back_when_declined(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $sam = User::factory()->withPermissions('gifts.view', 'gifts.create')->create(['name' => 'Sam Okafor']);
        $manager = User::factory()->withPermissions('gifts.view', 'gifts.create', 'gifts.manage')->create(['name' => 'Helena Brandt']);
        $otherManager = User::factory()->withPermissions('gifts.view', 'gifts.manage')->create(['name' => 'Derek Lamar']);
        $form = ['direction' => 'received', 'kind' => 'gift', 'counterparty' => 'Nordic Fixings, Jo Hale', 'description' => 'Branded pen', 'value' => '20', 'occurred_on' => '2026-12-09'];

        $this->actingAs($sam)->post(route('gifts.store'), $form)->assertSessionHas('status', 'Declared and noted. Nothing more to do.');
        $pen = Gift::latest('id')->first();
        $this->assertSame('noted', $pen->status);

        $this->post(route('gifts.store'), [...$form, 'value' => 'lots', 'occurred_on' => '2024-01-01'])->assertSessionHasErrors(['value', 'occurred_on']);
        $this->post(route('gifts.store'), [...$form, 'kind' => 'hospitality', 'supplier_id' => $supplier->id, 'description' => 'Two tickets to the cup final', 'value' => '150.00', 'reason' => 'Account review over lunch'])
            ->assertSessionHas('status', 'Declared. It’s worth £50.00 or more, so a manager will approve or decline it.');
        $tickets = Gift::latest('id')->first();
        $this->assertSame(['pending', 15_000, 'Hospitality from Nordic Fixings, Jo Hale'], [$tickets->status, $tickets->value_cents, $tickets->title()]);
        $this->assertSame(1, $manager->notifications()->count());
        $this->assertSame(1, $otherManager->notifications()->count());
        $this->assertSame(0, $sam->notifications()->count());

        $this->get(route('gifts.index'))->assertOk()->assertDontSee('To decide')->assertSeeInOrder(['Yours waiting', '1', 'Yours this year', '2 · £170.00', $tickets->title(), $pen->title()]);
        $this->post(route('gifts.decide', $tickets), ['decision' => 'approved'])->assertForbidden();
        $hers = Gift::create(['user_id' => $manager->id, 'direction' => 'given', 'kind' => 'hospitality', 'counterparty' => 'Brightline IT', 'description' => 'Dinner', 'value_cents' => 8_000, 'occurred_on' => '2026-12-01', 'status' => 'pending']);
        $this->get(route('gifts.show', $hers))->assertNotFound();

        $this->actingAs($manager)->get(route('gifts.index'))->assertOk()->assertSeeInOrder(['To decide', '2', 'Sam Okafor', 'Helena Brandt']);
        $this->post(route('gifts.decide', $hers), ['decision' => 'approved'])->assertForbidden();
        $this->post(route('gifts.decide', $tickets), ['decision' => 'declined'])->assertSessionHasErrorsIn('decide', ['decision_note' => 'Say why, so they know what to do.']);
        $this->post(route('gifts.decide', $tickets), ['decision' => 'declined', 'decision_note' => 'Too much while their tender is open.'])->assertSessionHas('status', 'Declined. Sam Okafor has been told.');
        $this->post(route('gifts.decide', $tickets), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame('Declined: Hospitality from Nordic Fixings, Jo Hale', DatabaseNotification::where('notifiable_id', $sam->id)->latest('id')->first()->data['title']);

        $this->actingAs($otherManager)->post(route('gifts.decide', $hers), ['decision' => 'approved'])->assertSessionHas('status', 'Approved. Helena Brandt has been told.');
        $this->get(route('gifts.show', $hers))->assertOk()->assertSeeInOrder(['Approved', 'Dinner', 'Given by', 'Helena Brandt', 'Approved', 'by Derek Lamar'])->assertDontSee('Also with');
        $this->get(route('gifts.show', $tickets))->assertOk()->assertSeeInOrder(['Also with Nordic Fixings, Jo Hale in the last year', 'Branded pen', 'Sam Okafor', '£20.00', 'Noted']);

        $tickets->refresh();
        $this->assertTrue($tickets->mustBeGivenBack());
        $this->assertFalse($tickets->isGiveBackOverdue());
        $this->travel(8)->days();
        $this->assertTrue($tickets->isGiveBackOverdue());

        $this->actingAs($sam)->get(route('gifts.show', $tickets))->assertOk()->assertSee('to give back')->assertSee('Too much while their tender is open.')->assertSee('Mark as given back');
        $this->post(route('gifts.give-back', $tickets), ['given_back_on' => '2026-12-30'])->assertSessionHasErrorsIn('giveBack', 'given_back_on');
        $this->post(route('gifts.give-back', $tickets), ['given_back_on' => '2026-12-17'])->assertSessionHas('status', 'Marked as given back.');
        $this->assertSame('2026-12-17', $tickets->fresh()->given_back_on->toDateString());
        $this->post(route('gifts.give-back', $tickets), ['given_back_on' => '2026-12-17'])->assertStatus(409);

        $this->post(route('gifts.store'), [...$form, 'description' => 'Hamper', 'value' => '60']);
        $hamper = Gift::latest('id')->first();
        $this->post(route('gifts.withdraw', $hamper))->assertSessionHas('status', 'Withdrawn.');
        $this->post(route('gifts.withdraw', $hamper))->assertStatus(409);
        $this->actingAs($manager)->post(route('gifts.withdraw', $tickets))->assertForbidden();
    }
}
