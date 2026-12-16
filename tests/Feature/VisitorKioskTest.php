<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visitor;
use App\Support\VisitorKiosk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VisitorKioskTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        $this->travelTo('2026-12-16 09:00:00');
        $this->host = User::factory()->create(['name' => 'Helena Brandt', 'email' => 'helena@fortvale.test']);
    }

    public function test_a_visitor_signs_in_on_the_tablet_and_the_host_hears(): void
    {
        $token = VisitorKiosk::makeToken();

        $this->get(route('kiosk.show', $token))->assertOk()->assertSee('Who are you visiting?')->assertSee('<option value="Helena Brandt">', false);
        $this->post(route('kiosk.sign-in', $token), ['name' => 'Sam Supplier', 'company' => 'Acme', 'host' => 'helena brandt'])
            ->assertRedirect(route('kiosk.show', $token))
            ->assertSessionHas('status', 'Welcome, Sam Supplier. We’ve told Helena Brandt you’re here.');

        $visitor = Visitor::sole();
        $this->assertSame([$this->host->id, 'Acme'], [$visitor->host_id, $visitor->company]);
        $this->assertTrue($visitor->isOnSite());
        $this->assertSame('Sam Supplier is at reception', $this->host->notifications()->sole()->data['title']);

        $this->post(route('kiosk.sign-in', $token), ['name' => 'Someone', 'host' => 'Nobody Here'])->assertSessionHasErrors('host');

        $this->post(route('kiosk.sign-out', $token), ['name' => 'Wrong Name'])->assertSessionHasErrors('leaving_name', null, 'leaving');
        $this->post(route('kiosk.sign-out', $token), ['name' => 'sam supplier'])->assertSessionHas('status', 'Thanks for visiting. You’re signed out.');
        $this->assertTrue($visitor->fresh()->hasLeft());
    }

    public function test_an_expected_visitor_signs_in_to_their_booking(): void
    {
        $token = VisitorKiosk::makeToken();
        $expected = Visitor::create(['name' => 'Jo Bloggs', 'host_id' => $this->host->id, 'expected_at' => '2026-12-16 10:00:00', 'purpose' => 'Audit']);

        $this->post(route('kiosk.sign-in', $token), ['name' => 'Jo Bloggs', 'host' => 'Helena Brandt']);

        $this->assertSame(1, Visitor::count());
        $this->assertNotNull($expected->fresh()->arrived_at);
    }

    public function test_only_the_current_link_works_and_admins_make_it(): void
    {
        $this->get('/kiosk/'.str_repeat('a', 48))->assertNotFound();

        $admin = User::factory()->withPermissions('visitors.view', 'visitors.edit')->create();
        $this->actingAs($admin)->post(route('visitors.kiosk.set-up'))->assertSessionHas('kiosk_link');
        $link = session('kiosk_link');
        $this->get($link)->assertOk();

        $this->post(route('visitors.kiosk.set-up'));
        $this->get($link)->assertNotFound();

        $this->delete(route('visitors.kiosk.turn-off'))->assertRedirect(route('visitors.index'));
        $this->assertFalse(VisitorKiosk::isSetUp());

        $this->actingAs(User::factory()->withPermissions('visitors.view')->create())->post(route('visitors.kiosk.set-up'))->assertForbidden();
    }
}
