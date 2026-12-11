<?php

namespace Tests\Feature;

use App\Models\DeliveryDiscrepancy;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_goods_go_back_once_authorised_leave_stock_and_get_credited(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $nordic = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $store = Warehouse::factory()->create(['name' => 'Main store']);
        $bolts = StockItem::factory()->create(['name' => 'M10 anchor bolt', 'sku' => 'BOLT-M10', 'unit' => 'boxes', 'supplier_id' => $nordic->id]);
        $bolts->record('in', $store->id, 3, null, null, null);
        $discrepancy = DeliveryDiscrepancy::create(['supplier_id' => $nordic->id, 'received_on' => '2026-12-08', 'kind' => 'damaged', 'item' => 'Drill bits, 10 mm', 'quantity_expected' => 6, 'quantity_received' => 6, 'status' => 'open']);
        $this->actingAs(User::factory()->withPermissions('supplier_returns.view', 'supplier_returns.create', 'supplier_returns.edit', 'discrepancies.view')->create());

        $this->get(route('supplier-returns.create', ['discrepancy' => $discrepancy->id]))->assertOk()->assertSee('value="Drill bits, 10 mm"', false)->assertSee('<option value="damaged" selected>', false);
        $this->post(route('supplier-returns.store'), ['supplier_id' => $nordic->id, 'reason' => 'faulty', 'lines' => [['description' => '', 'quantity' => '']]])
            ->assertSessionHasErrors(['lines' => 'Add at least one item to send back.']);
        $this->post(route('supplier-returns.store'), ['supplier_id' => $nordic->id, 'reason' => 'faulty', 'lines' => [['description' => 'Drill bits', 'quantity' => '']]])
            ->assertSessionHasErrors(['lines.0.quantity' => 'How many?']);
        $response = $this->post(route('supplier-returns.store'), [
            'supplier_id' => $nordic->id, 'reason' => 'damaged', 'delivery_discrepancy_id' => $discrepancy->id,
            'lines' => [['description' => 'Drill bits, 10 mm', 'quantity' => 6, 'unit_price' => '2.50'], ['stock_item_id' => $bolts->id, 'quantity' => 5, 'unit_price' => '9.10']],
        ]);
        $return = SupplierReturn::sole();
        $response->assertSessionHas('status', "{$return->number()} started. Ask Nordic Fixings for a return authorisation.");
        $this->assertSame(['M10 anchor bolt', 6050], [$return->lines[1]->description, $return->valueCents()]);

        $this->post(route('supplier-returns.send', $return))->assertStatus(409);
        $this->post(route('supplier-returns.authorise', $return), [])->assertSessionHasErrors(['rma_reference' => 'Give the supplier’s return number.'], errorBag: 'authorise');
        $this->post(route('supplier-returns.authorise', $return), ['rma_reference' => 'RMA-5521']);
        $this->assertSame(['authorised', '2026-12-10'], [$return->refresh()->status, $return->authorised_on->toDateString()]);

        $this->post(route('supplier-returns.send', $return), ['sent_on' => '2026-12-10'])
            ->assertSessionHasErrors(['warehouse_id' => 'Say which store the stock items leave from.'], errorBag: 'send');
        $this->post(route('supplier-returns.send', $return), ['sent_on' => '2026-12-10', 'warehouse_id' => $store->id])
            ->assertSessionHasErrors(['warehouse_id' => 'There are only 3 boxes in Main store.'], errorBag: 'send');
        $this->assertSame('authorised', $return->refresh()->status);
        $bolts->record('in', $store->id, 4, null, null, null);
        $this->post(route('supplier-returns.send', $return), ['sent_on' => '2026-12-10', 'warehouse_id' => $store->id, 'carrier' => 'DPD', 'tracking_number' => '1550 7781'])
            ->assertSessionHas('status', 'Sent. It’s waiting for the credit now.');
        $this->assertSame(['sent', 2], [$return->refresh()->status, $bolts->fresh()->onHand()]);
        $this->assertSame("Returned to supplier ({$return->number()})", $bolts->movements()->latest('id')->value('reason'));

        $this->travelTo('2027-01-12 10:00:00');
        $this->get(route('supplier-returns.index'))->assertOk()->assertSeeInOrder(['Waiting for credit', '1', 'Late', '1', $return->number(), '6 × Drill bits, 10 mm, 5 × M10 anchor bolt', '£60.50', 'sent 10 Dec']);
        $this->post(route('supplier-returns.close', $return), ['outcome' => 'credited'])->assertSessionHasErrors(['credit' => 'Say how much the credit note is for.'], errorBag: 'close');
        $this->post(route('supplier-returns.close', $return), ['outcome' => 'credited', 'credit' => '60.50'])->assertSessionHas('status', 'Credit recorded.');
        $this->assertSame(['credited', 6050, '2027-01-12'], [$return->refresh()->status, $return->credit_cents, $return->closed_on->toDateString()]);
        $this->post(route('supplier-returns.close', $return), ['outcome' => 'closed', 'note' => 'again'])->assertStatus(409);
    }

    public function test_a_late_authorise_or_close_does_not_undo_what_someone_else_saved(): void
    {
        $this->actingAs(User::factory()->withPermissions('supplier_returns.view', 'supplier_returns.edit')->create());
        $return = SupplierReturn::create(['supplier_id' => Supplier::factory()->create()->id, 'reason' => 'faulty', 'status' => 'requested']);

        // Another request changes the row after this one has loaded it.
        $meanwhile = function (array $changes) use ($return): void {
            SupplierReturn::flushEventListeners();
            $done = false;
            SupplierReturn::retrieved(function (SupplierReturn $loaded) use (&$done, $changes, $return): void {
                if (! $done && $loaded->id === $return->id) {
                    $done = true;
                    SupplierReturn::query()->whereKey($return->id)->toBase()->update($changes);
                }
            });
        };

        $meanwhile(['status' => 'sent', 'rma_reference' => 'RMA-1', 'authorised_on' => '2026-12-01', 'sent_on' => '2026-12-02']);
        $this->post(route('supplier-returns.authorise', $return), ['rma_reference' => 'RMA-2'])->assertStatus(409);
        $this->assertSame(['sent', 'RMA-1'], [$return->fresh()->status, $return->fresh()->rma_reference]);

        $meanwhile(['status' => 'credited', 'credit_cents' => 4000, 'closed_on' => '2026-12-09']);
        $this->post(route('supplier-returns.close', $return), ['outcome' => 'closed', 'note' => 'Replaced instead'])->assertStatus(409);
        $this->assertSame(['credited', 4000, null], [$return->fresh()->status, $return->fresh()->credit_cents, $return->fresh()->notes]);
    }

    public function test_people_who_only_follow_returns_cannot_change_them(): void
    {
        $return = SupplierReturn::create(['supplier_id' => Supplier::factory()->create()->id, 'reason' => 'surplus', 'status' => 'requested']);
        $return->lines()->create(['description' => 'Spare filters', 'quantity' => 4]);

        $this->actingAs(User::factory()->withPermissions('supplier_returns.view')->create())
            ->get(route('supplier-returns.show', $return))->assertOk()->assertSee('Spare filters')->assertDontSee('Record authorisation');
        $this->post(route('supplier-returns.authorise', $return), ['rma_reference' => 'X'])->assertForbidden();
        $this->get(route('supplier-returns.create'))->assertForbidden();
    }
}
