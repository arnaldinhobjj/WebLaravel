<?php

namespace Tests\Feature;

use App\Models\SupplyRequest;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SupplyRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_ask_for_supplies_and_stores_fulfil_or_decline_them(): void
    {
        Notification::fake();
        $priya = User::factory()->withPermissions('supplies.view', 'supplies.create')->create(['name' => 'Priya Natarajan']);
        $stores = User::factory()->withPermissions('supplies.view', 'supplies.create', 'supplies.edit')->create();

        $this->actingAs($priya)->post(route('supplies.store'), ['item' => 'A4 paper', 'quantity' => 5])->assertSessionHas('status', 'Asked stores for 5 × A4 paper.');
        $this->post(route('supplies.store'), ['item' => 'Label printer', 'quantity' => 1, 'note' => 'For goods in']);
        $this->post(route('supplies.store'), ['item' => 'Sticky notes', 'quantity' => 2]);
        [$paper, $printer, $notes] = SupplyRequest::orderBy('id')->get()->all();

        $this->get(route('supplies.index', ['tab' => 'waiting']))->assertOk()->assertSee('A4 paper')->assertDontSee('Fulfilled</button>', false);
        $this->post(route('supplies.handle', $paper), ['outcome' => 'fulfilled'])->assertForbidden();
        $this->post(route('supplies.cancel', $notes))->assertSessionHas('status', 'Request cancelled.');

        $this->actingAs($stores)->get(route('supplies.index'))->assertOk()->assertSeeInOrder(['A4 paper', 'Label printer'])->assertDontSee('Sticky notes');
        $this->post(route('supplies.cancel', $paper))->assertForbidden();
        $this->post(route('supplies.handle', $paper), ['outcome' => 'fulfilled'])->assertSessionHas('status', 'Fulfilled 5 × A4 paper for Priya Natarajan.');
        $this->post(route('supplies.handle', $paper), ['outcome' => 'declined', 'response' => 'Too late'])->assertSessionHas('status', 'That request has already been dealt with.');
        $this->post(route('supplies.handle', $printer), ['outcome' => 'declined'])->assertSessionHasErrors(['response' => 'Say why it’s declined.']);
        $this->post(route('supplies.handle', $printer), ['outcome' => 'declined', 'response' => 'Order it through a purchase order']);

        $this->assertSame(['fulfilled', 'declined', 'cancelled'], SupplyRequest::orderBy('id')->pluck('status')->all());
        $this->assertSame('fulfilled', $paper->fresh()->status);
        Notification::assertSentToTimes($priya, DueDateReminder::class, 2);
        Notification::assertSentTo($priya, DueDateReminder::class, fn (DueDateReminder $reminder): bool => $reminder->title === 'Your request for Label printer was declined');

        $this->actingAs($priya)->post(route('supplies.cancel', $printer))->assertSessionHas('status', 'Stores have already dealt with that request.');
    }
}
