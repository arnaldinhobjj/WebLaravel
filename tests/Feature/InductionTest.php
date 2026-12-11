<?php

namespace Tests\Feature;

use App\Models\SiteInduction;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InductionTest extends TestCase
{
    use RefreshDatabase;

    private function safetyLead(): User
    {
        return User::factory()->withPermissions('inductions.view', 'inductions.edit')->create(['name' => 'Helena Brandt']);
    }

    public function test_staff_and_contractors_are_inducted_for_twelve_months(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($this->safetyLead())->post(route('inductions.store'), ['who' => 'staff', 'user_id' => $tom->id, 'inducted_on' => '2026-12-01'])
            ->assertSessionHas('status', 'Inducted Tom Achebe until 1 Dec 2027.');
        $this->post(route('inductions.store'), ['who' => 'staff', 'user_id' => $tom->id, 'inducted_on' => '2026-12-09'])
            ->assertSessionHasErrors(['user_id' => 'They already have an induction on record; renew it instead.']);
        $this->post(route('inductions.store'), ['who' => 'contractor', 'contractor_name' => 'Jo Price', 'company' => 'Sparks Electrical', 'inducted_on' => '2026-01-05'])
            ->assertSessionHasNoErrors();
        $this->post(route('inductions.store'), ['who' => 'contractor', 'contractor_name' => 'Jo Price', 'company' => 'Sparks Electrical', 'inducted_on' => '2026-12-09'])
            ->assertSessionHasErrors(['company' => 'That contractor already has an induction on record; renew it instead.']);
        $this->post(route('inductions.store'), ['who' => 'contractor', 'contractor_name' => 'Old Hand', 'company' => 'X', 'inducted_on' => '2025-11-01'])
            ->assertSessionHasErrors(['inducted_on' => 'That induction would already have run out.']);
        $this->post(route('inductions.store'), ['who' => 'contractor', 'inducted_on' => '2026-12-09'])->assertSessionHasErrors(['contractor_name', 'company']);

        $jo = SiteInduction::where('contractor_name', 'Jo Price')->sole();
        $this->assertTrue($jo->isExpiringSoon());
        $this->get(route('inductions.index', ['filter' => 'expiring']))->assertOk()->assertSee('Jo Price')->assertSee('Sparks Electrical')->assertDontSee('Tom Achebe');
        $this->get(route('inductions.index', ['q' => 'sparks']))->assertSee('Jo Price')->assertDontSee('Tom Achebe');

        $this->travelTo('2027-01-10 10:00:00');
        $this->get(route('inductions.index', ['filter' => 'expired']))->assertSee('Jo Price')->assertSee('Expired');
        $this->post(route('inductions.renew', $jo))->assertSessionHas('status', 'Renewed Jo Price until 10 Jan 2028.');
        $this->assertSame(0, SiteInduction::expired()->count());
    }

    public function test_search_matches_underscores_literally(): void
    {
        SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Sparks_Electrical', 'inducted_on' => today(), 'expires_on' => today()->addYear()]);
        SiteInduction::create(['contractor_name' => 'Sam Field', 'company' => 'Sparks Electrical', 'inducted_on' => today(), 'expires_on' => today()->addYear()]);

        $this->actingAs($this->safetyLead())->get(route('inductions.index', ['q' => 'Sparks_']))->assertSee('Jo Price')->assertDontSee('Sam Field');
    }

    public function test_everyone_can_check_but_only_the_safety_team_records(): void
    {
        $induction = SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Sparks', 'inducted_on' => today(), 'expires_on' => today()->addYear()]);
        $this->actingAs(User::factory()->create())->get(route('inductions.index'))->assertOk()->assertSee('Jo Price')->assertDontSee('Record induction');
        $this->post(route('inductions.renew', $induction))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('inductions.index'))->assertForbidden();
    }
}
