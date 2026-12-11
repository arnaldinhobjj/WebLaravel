<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_asks_and_purchasing_raise_a_draft_order_from_it(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $nordic = Supplier::factory()->create(['name' => 'Nordic Tools']);
        Supplier::factory()->blocked()->create(['name' => 'Banned Ltd']);
        $buyer = User::factory()->withPermissions('purchase_requests.manage', 'purchase_orders.view', 'purchase_orders.create', 'purchase_orders.edit')->create(['name' => 'Bea Buyer']);
        $amir = User::factory()->create(['name' => 'Amir Shah']);

        $this->actingAs($amir)->post(route('purchase-requests.store'), ['item' => 'Label printer', 'quantity' => 1, 'estimate' => 'lots', 'reason' => '', 'link' => 'printer.example'])
            ->assertSessionHasErrors(['estimate' => 'Give the rough cost in pounds, e.g. 45 or 1,250.00.', 'reason' => 'Say what it’s for, so purchasing can decide.', 'link' => 'Paste the whole web address, starting https://.']);
        $response = $this->post(route('purchase-requests.store'), ['item' => 'Label printer', 'quantity' => 2, 'estimate' => '180', 'needed_by' => '2026-12-18', 'reason' => 'Goods in labels by hand.', 'link' => 'https://shop.example/printer', 'supplier_id' => $nordic->id]);
        $purchase = PurchaseRequest::sole();
        $response->assertSessionHas('status', "Sent {$purchase->number()} to purchasing. You’ll hear when it’s ordered.");
        $this->assertSame([2, 18000, 'pending', $amir->id], [$purchase->quantity, $purchase->estimate_cents, $purchase->status, $purchase->requested_by_id]);
        $this->assertSame(['Purchase request: 2 × Label printer — Amir Shah, about £180.00, needed by Fri 18 Dec.'], $buyer->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $this->get(route('purchase-requests.index'))->assertOk()->assertDontSee('Raise a draft order')->assertSeeInOrder(['Yours waiting', '1', '£180.00', $purchase->number(), '2 × Label printer', 'Needed by 18 Dec', 'Amir Shah', 'Waiting']);
        $this->post(route('purchase-requests.order', $purchase), ['supplier_id' => $nordic->id, 'quantity' => 2, 'unit_price' => '90'])->assertForbidden();

        $this->actingAs($buyer)->get(route('purchase-requests.show', $purchase))->assertOk()->assertSee('Raise a draft order')->assertSee('value="90.00"', false);
        $this->post(route('purchase-requests.order', $purchase), ['supplier_id' => Supplier::where('name', 'Banned Ltd')->value('id'), 'quantity' => 2, 'unit_price' => '90'])
            ->assertSessionHasErrorsIn('order', ['supplier_id' => 'Banned Ltd is blocked, so nothing can be ordered from them.']);
        $response = $this->post(route('purchase-requests.order', $purchase), ['supplier_id' => $nordic->id, 'quantity' => 2, 'unit_price' => '89.50']);
        $order = PurchaseOrder::sole();
        $response->assertRedirect(route('purchase-orders.show', $order))
            ->assertSessionHas('status', "Purchase order #{$order->id} saved as a draft from {$purchase->number()}. Check it and submit it.");

        $this->assertSame(['Label printer', 'draft', $buyer->id, 17900, '2026-12-18'], [$order->title, $order->status, $order->requested_by_id, $order->total_cents, $order->needed_by->toDateString()]);
        $this->assertStringStartsWith("{$purchase->number()} from Amir Shah: Goods in labels by hand.", $order->description);
        $this->assertSame([['Label printer', 2, 8950]], $order->lines->map(fn ($line): array => [$line->description, $line->quantity, $line->unit_price_cents])->all());
        $this->assertSame(['ordered', $order->id, $buyer->id], [$purchase->fresh()->status, $purchase->fresh()->purchase_order_id, $purchase->fresh()->decided_by_id]);
        $this->assertSame(["Ordering: Label printer — Bea Buyer raised purchase order #{$order->id} with Nordic Tools."], $amir->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $this->post(route('purchase-requests.order', $purchase), ['supplier_id' => $nordic->id, 'quantity' => 2, 'unit_price' => '89.50'])->assertStatus(409);
        $this->post(route('purchase-requests.decline', $purchase), ['decision_note' => 'Too late'])->assertStatus(409);
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_people_see_only_their_own_and_can_withdraw_or_be_declined(): void
    {
        $buyer = User::factory()->withPermissions('purchase_requests.manage')->create(['name' => 'Bea Buyer']);
        $amir = User::factory()->create();
        $sam = User::factory()->create();
        $mine = PurchaseRequest::create(['requested_by_id' => $amir->id, 'item' => 'Standing desk', 'quantity' => 1, 'reason' => 'Back trouble', 'status' => 'pending']);
        $theirs = PurchaseRequest::create(['requested_by_id' => $sam->id, 'item' => 'Office chair', 'quantity' => 1, 'reason' => 'Broken', 'status' => 'pending']);

        $this->actingAs($amir)->get(route('purchase-requests.index', ['tab' => 'all']))->assertOk()->assertSee('Standing desk')->assertDontSee('Office chair');
        $this->get(route('purchase-requests.show', $theirs))->assertNotFound();
        $this->post(route('purchase-requests.withdraw', $theirs))->assertForbidden();
        $this->post(route('purchase-requests.decline', $mine), ['decision_note' => 'No'])->assertForbidden();

        $this->actingAs($buyer)->get(route('purchase-requests.index'))->assertOk()->assertSee('Standing desk')->assertSee('Office chair')->assertDontSee('Raise a draft order');
        $this->get(route('purchase-requests.show', $mine))->assertOk()->assertDontSee('Raise a draft order')->assertSee('Decline it');
        $this->post(route('purchase-requests.decline', $mine), ['decision_note' => ''])->assertSessionHasErrorsIn('decline', ['decision_note' => 'Say why, so they know what to do instead.']);
        $this->post(route('purchase-requests.decline', $mine), ['decision_note' => 'Ask occupational health first.'])->assertSessionHas('status', "Declined {$mine->number()}. {$amir->name} has been told.");
        $this->assertSame(['declined', 'Ask occupational health first.'], [$mine->fresh()->status, $mine->fresh()->decision_note]);
        $this->assertSame(['Not ordered: Standing desk — Bea Buyer: Ask occupational health first.'], $amir->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $this->actingAs($sam)->post(route('purchase-requests.withdraw', $theirs))->assertSessionHas('status', "Withdrew {$theirs->number()}.");
        $this->post(route('purchase-requests.withdraw', $theirs))->assertStatus(409);
        $this->assertSame('withdrawn', $theirs->fresh()->status);
        $this->get(route('purchase-requests.show', $theirs))->assertOk()->assertSee('Withdrawn')->assertDontSee('I don’t need it any more');
    }
}
