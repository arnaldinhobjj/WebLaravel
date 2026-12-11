<?php

namespace Tests\Feature;

use App\Models\ItRenewal;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItRenewalTest extends TestCase
{
    use RefreshDatabase;

    public function test_domains_and_certificates_are_flagged_before_they_run_out_renewed_and_retired(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $it = User::factory()->withPermissions('renewals.view', 'renewals.create', 'renewals.edit')->create(['name' => 'Sam Okafor']);

        $this->actingAs($it)->post(route('renewals.store'), ['kind' => 'domain', 'name' => 'not a domain', 'expires_on' => '2027-03-01'])
            ->assertSessionHasErrors(['name' => 'That doesn’t look like a domain name, e.g. fortvale.co.uk.']);
        $this->post(route('renewals.store'), ['kind' => 'domain', 'name' => 'Fortvale.CO.UK', 'provider' => 'Gandi', 'expires_on' => '2026-12-28', 'auto_renews' => '1', 'owner_id' => $it->id, 'used_for' => 'Website and email'])
            ->assertSessionHas('status', 'fortvale.co.uk added. It runs out on 28 Dec 2026.');
        $domain = ItRenewal::sole();
        ItRenewal::create(['kind' => 'certificate', 'name' => 'vpn.fortvale.co.uk', 'expires_on' => '2026-12-01', 'status' => 'active']);
        ItRenewal::create(['kind' => 'certificate', 'name' => '*.fortvale.co.uk', 'expires_on' => '2027-02-20', 'status' => 'active']);

        $this->get(route('renewals.index'))->assertOk()->assertSeeInOrder([
            'Run out', '1', 'In the next 30 days', '1', 'In the next 90 days', '2', 'Renewed by hand', '2',
            'vpn.fortvale.co.uk', '1 Dec 2026', 'ran out 9 days ago',
            'fortvale.co.uk', 'Website and email', 'Domain name', 'Gandi', '28 Dec 2026', '18 days left', 'By itself', 'Sam Okafor',
            '*.fortvale.co.uk', '20 Feb 2027',
        ]);
        $this->get(route('renewals.index', ['kind' => 'domain']))->assertSee('Gandi')->assertDontSee('vpn.fortvale.co.uk');

        $this->post(route('renewals.renew', $domain), ['expires_on' => '2026-12-20'])
            ->assertSessionHasErrors(['expires_on' => 'The new expiry has to be after 28 Dec 2026 and in the future.'], errorBag: 'renew');
        $this->post(route('renewals.renew', $domain), ['expires_on' => '2028-12-28', 'note' => '2 years'])->assertSessionHas('status', 'Renewed until 28 Dec 2028.');
        $this->get(route('renewals.show', $domain))->assertSeeInOrder(['runs out Thu 28 Dec 2028', 'Renewals', '10 Dec 2026', '28 Dec 2026', '28 Dec 2028', 'Sam Okafor', '2 years']);

        $this->post(route('renewals.retire', $domain), ['retired_reason' => ''])->assertSessionHasErrors(['retired_reason' => 'Say why it’s no longer needed.'], errorBag: 'retire');
        $this->post(route('renewals.retire', $domain), ['retired_reason' => 'Moved to the group domain'])->assertSessionHas('status', 'Retired. It won’t be flagged any more.');
        $this->post(route('renewals.renew', $domain), ['expires_on' => '2029-12-28'])->assertStatus(409);
        $this->get(route('renewals.index', ['tab' => 'retired']))->assertSee('fortvale.co.uk')->assertDontSee('vpn.fortvale.co.uk');
    }

    public function test_domains_and_certificates_need_their_permissions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $renewal = ItRenewal::create(['kind' => 'certificate', 'name' => 'vpn.fortvale.co.uk', 'expires_on' => '2027-01-01', 'status' => 'active']);

        $this->actingAs(User::factory()->create())->get(route('renewals.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('renewals.view')->create())->get(route('renewals.show', $renewal))->assertOk()->assertDontSee('Retire it');
        $this->post(route('renewals.renew', $renewal), ['expires_on' => '2028-01-01'])->assertForbidden();
        $this->post(route('renewals.store'), ['kind' => 'domain', 'name' => 'x.com', 'expires_on' => '2027-01-01'])->assertForbidden();
    }
}
