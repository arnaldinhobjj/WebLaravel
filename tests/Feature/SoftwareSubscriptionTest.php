<?php

namespace Tests\Feature;

use App\Models\SoftwareSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftwareSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscriptions_show_their_cost_licences_and_notice_date(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $it = User::factory()->withPermissions('subscriptions.view', 'subscriptions.create', 'subscriptions.edit')->create(['name' => 'Ivy Tran']);
        $reader = User::factory()->withPermissions('subscriptions.view')->create();

        $this->actingAs($it)->post(route('subscriptions.store'), ['name' => 'Office suite', 'category' => 'productivity', 'billing' => 'monthly', 'cost' => 'a lot', 'seats_total' => 10, 'seats_used' => 12, 'renews_on' => '2026-12-01', 'notice_days' => 30])
            ->assertSessionHasErrors(['cost' => 'Give the price in pounds, e.g. 49 or 1,200.00.', 'seats_used' => 'More licences are used than are paid for.', 'renews_on' => 'Give the next renewal date.']);
        $this->post(route('subscriptions.store'), ['name' => 'Office suite', 'vendor' => 'Northwind', 'category' => 'productivity', 'billing' => 'monthly', 'cost' => '312.50', 'seats_total' => 25, 'seats_used' => 18, 'renews_on' => '2026-12-28', 'auto_renews' => '1', 'notice_days' => 0, 'owner_id' => $it->id])
            ->assertSessionHas('status', 'Added Office suite. It renews on 28 Dec 2026.');
        $this->post(route('subscriptions.store'), ['name' => 'Drawing tool', 'category' => 'design', 'billing' => 'annual', 'cost' => '1,200', 'renews_on' => '2027-01-15', 'auto_renews' => '1', 'notice_days' => 30])->assertSessionHasNoErrors();
        $this->post(route('subscriptions.store'), ['name' => 'Payroll', 'category' => 'finance', 'billing' => 'annual', 'cost' => '2400', 'renews_on' => '2027-09-01', 'auto_renews' => '0', 'notice_days' => 60])->assertSessionHasNoErrors();

        $this->actingAs($reader)->get(route('subscriptions.index'))->assertOk()->assertDontSee('Add a subscription')->assertDontSee('Renewed')
            ->assertSeeInOrder([
                'A year', '£7,350.00', 'A month', '£612.50', 'Renewing in 60 days', '2', 'Unused licences', '7',
                'Office suite', 'Northwind · Email, documents and chat', '£312.50 a month', '£3,750.00 a year', '18 of 25 used', '7 unused', '28 Dec 2026', 'notice by 28 Dec', 'Ivy Tran',
                'Drawing tool', '£1,200.00 a year', '15 Jan 2027', 'notice by 16 Dec',
                'Payroll', '1 Sep 2027', 'doesn’t renew by itself',
            ]);
        $this->post(route('subscriptions.store'), ['name' => 'Sneaky', 'category' => 'other', 'billing' => 'annual', 'cost' => '1', 'renews_on' => '2027-01-01', 'notice_days' => 0])->assertForbidden();

        $suite = SoftwareSubscription::where('name', 'Office suite')->sole();
        $this->actingAs($it)->post(route('subscriptions.renew', $suite), ['renews_on' => '2026-12-28', 'cost' => '330'])
            ->assertSessionHas('status', 'Office suite renewed. Next renewal 28 Jan 2027 at £330.00.');
        $this->post(route('subscriptions.renew', $suite), ['renews_on' => '2026-12-28'])->assertSessionHasErrorsIn('renew'.$suite->id, ['renews_on' => 'Someone has already recorded this renewal; reload the page.']);
        $this->assertSame(['2027-01-28', 33000], [$suite->fresh()->renews_on->toDateString(), $suite->fresh()->cost_cents]);

        $this->post(route('subscriptions.cancel', $suite), ['cancelled_on' => '2027-01-28'])->assertSessionHas('status', 'Cancelled Office suite. It ends on 28 Jan 2027.');
        $this->post(route('subscriptions.renew', $suite), ['renews_on' => '2027-01-28'])->assertStatus(409);
        $this->get(route('subscriptions.index', ['tab' => 'cancelled']))->assertSeeInOrder(['Office suite', '28 Jan 2027']);
        $this->get(route('subscriptions.index'))->assertDontSee('Office suite')->assertSeeInOrder(['A year', '£3,600.00']);
    }
}
