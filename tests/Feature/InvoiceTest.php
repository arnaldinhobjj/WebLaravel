<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $approver;

    private PurchaseOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->clerk = User::factory()->withPermissions('invoices.view', 'invoices.create', 'invoices.edit', 'invoices.approve', 'purchase_orders.view')->create();
        $this->approver = User::factory()->withPermissions('invoices.view', 'invoices.approve')->create(['name' => 'Alex Morgan']);
        $this->order = PurchaseOrder::factory()->submitted(12500)->create();
        $this->order->move('approve', $this->approver);
    }

    public function test_an_invoice_is_matched_approved_by_someone_else_and_paid(): void
    {
        $this->actingAs($this->clerk)->get(route('invoices.create', ['purchase_order' => $this->order->id]))->assertSee('value="250.00"', false);
        $this->post(route('invoices.store'), [
            'supplier_id' => $this->order->supplier_id, 'purchase_order_id' => $this->order->id, 'number' => 'INV-1',
            'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '262.50',
        ])->assertSessionHas('status', 'Invoice INV-1 logged.');
        $invoice = Invoice::sole();

        $this->get(route('invoices.show', $invoice))
            ->assertSee('£12.50 more than purchase order #'.$this->order->id)
            ->assertSee('is Approved, not received yet.')
            ->assertSee('someone else has to approve it');
        $this->post(route('invoices.move', [$invoice, 'approve']))->assertForbidden();

        $this->post(route('invoices.store'), [
            'supplier_id' => $this->order->supplier_id, 'number' => 'INV-1', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '5',
        ])->assertSessionHasErrors(['number' => 'This supplier already has an invoice with that number.']);
        $this->post(route('invoices.store'), [
            'supplier_id' => Supplier::factory()->create()->id, 'purchase_order_id' => $this->order->id, 'number' => 'X-1', 'issued_on' => '2026-12-01', 'due_on' => '2026-11-30', 'amount' => '5',
        ])->assertSessionHasErrors(['purchase_order_id', 'due_on']);

        $this->actingAs($this->approver)->post(route('invoices.move', [$invoice, 'dispute']))->assertSessionHasErrors('dispute_reason');
        $this->post(route('invoices.move', [$invoice, 'dispute']), ['dispute_reason' => 'Delivery charge not agreed.'])->assertSessionHas('status', 'Invoice INV-1 disputed.');

        $this->actingAs($this->clerk)->put(route('invoices.update', $invoice), [
            'supplier_id' => $this->order->supplier_id, 'purchase_order_id' => $this->order->id, 'number' => 'INV-1', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'amount' => '250',
        ])->assertSessionHas('status', 'Saved.');
        $this->post(route('invoices.move', [$invoice, 'resolve']));
        $this->post(route('invoices.move', [$invoice, 'pay']))->assertForbidden();

        $this->actingAs($this->approver)->post(route('invoices.move', [$invoice, 'approve']))->assertSessionHas('status', 'Invoice INV-1 approved for payment.');
        $this->assertSame([$this->approver->id, 25000], [$invoice->fresh()->approved_by_id, $invoice->fresh()->amount_cents]);

        $this->actingAs($this->clerk)->post(route('invoices.move', [$invoice, 'pay']), ['paid_on' => '2026-12-05'])->assertSessionHasErrors('paid_on');
        $this->post(route('invoices.move', [$invoice, 'pay']), ['paid_on' => '2026-12-04', 'payment_reference' => 'BACS 1'])->assertSessionHas('status', 'Invoice INV-1 marked paid.');
        $this->get(route('invoices.edit', $invoice))->assertForbidden();
    }

    public function test_the_tabs_totals_and_csv(): void
    {
        Invoice::factory()->create(['number' => 'TO-APPROVE', 'amount_cents' => 10000]);
        Invoice::factory()->create(['number' => 'LATE', 'status' => 'approved', 'due_on' => '2026-12-01', 'amount_cents' => 5000]);
        Invoice::factory()->create(['number' => 'DONE', 'status' => 'paid', 'paid_on' => '2026-12-02', 'amount_cents' => 99900]);

        $this->actingAs($this->approver)->get(route('invoices.index'))
            ->assertSee('Unpaid: <strong>£150.00</strong>', false)->assertSee('£50.00 overdue.')
            ->assertSee('TO-APPROVE')->assertDontSee('LATE');
        $this->get(route('invoices.index', ['tab' => 'overdue']))->assertSee('LATE')->assertDontSee('TO-APPROVE');
        $this->get(route('invoices.index', ['tab' => 'paid']))->assertSee('DONE');

        $this->assertStringContainsString(',DONE,,2026-11-29,2026-12-29,999.00,Paid,', $this->get(route('invoices.export'))->streamedContent());
        $this->actingAs(User::factory()->create())->get(route('invoices.index'))->assertForbidden();
    }
}
