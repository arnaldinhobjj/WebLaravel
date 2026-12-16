<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visitor;
use App\Support\VisitorAgreement;
use App\Support\VisitorKiosk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VisitorAgreementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        $this->travelTo('2026-12-16 09:00:00');
        $this->admin = User::factory()->withPermissions('visitors.view', 'visitors.edit')->create(['name' => 'Helena Brandt']);
        $this->token = VisitorKiosk::makeToken();
    }

    public function test_visitors_must_agree_to_the_rules_and_the_version_is_kept(): void
    {
        $this->actingAs($this->admin)->put(route('visitors.kiosk.agreement'), ['agreement_title' => 'Site rules', 'agreement_text' => "Wear your badge.\nStay with your host."])
            ->assertSessionHas('status', 'Saved. Visitors agree to these rules when they sign in on the tablet.');
        $this->get(route('kiosk.show', $this->token))->assertSee('Stay with your host.')->assertSee('I’ve read and agree to the Site rules above');

        $this->post(route('kiosk.sign-in', $this->token), ['name' => 'Sam Supplier', 'host' => 'Helena Brandt'])->assertSessionHasErrors('agree');
        $this->assertSame(0, Visitor::count());

        $this->post(route('kiosk.sign-in', $this->token), ['name' => 'Sam Supplier', 'host' => 'Helena Brandt', 'agree' => '1']);
        $this->assertSame([1, '2026-12-16 09:00'], [Visitor::sole()->agreement_version, Visitor::sole()->agreed_at->format('Y-m-d H:i')]);

        // A change to the wording is a new version; saving it unchanged isn't.
        $this->put(route('visitors.kiosk.agreement'), ['agreement_title' => 'Site rules', 'agreement_text' => "Wear your badge.\nStay with your host."]);
        $this->assertSame(1, VisitorAgreement::current()['version']);
        $this->put(route('visitors.kiosk.agreement'), ['agreement_title' => 'Site rules', 'agreement_text' => 'Wear your badge at all times.']);
        $this->assertSame(2, VisitorAgreement::current()['version']);
        $this->get(route('visitors.index'))->assertSee('Agreed to rules v1');
    }

    public function test_a_pass_needs_the_agreement_too(): void
    {
        VisitorAgreement::save('NDA', 'Keep what you see confidential.');
        $visitor = Visitor::create(['name' => 'Jo Bloggs', 'host_id' => $this->admin->id, 'expected_at' => '2026-12-16 10:00:00']);
        $code = $visitor->issuePass();

        $this->get(route('visitor-pass.show', $code))->assertSee('NDA: you’ll agree to these when you sign in');
        $this->post(route('kiosk.pass', $this->token), ['code' => $code])->assertSessionHasErrors('agree', null, 'pass');
        $this->assertTrue($visitor->fresh()->isExpected());

        $this->post(route('kiosk.pass', $this->token), ['code' => $code, 'agree' => '1']);
        $this->assertSame(1, $visitor->fresh()->agreement_version);
    }

    public function test_without_rules_visitors_are_not_asked(): void
    {
        $this->get(route('kiosk.show', $this->token))->assertDontSee('I’ve read and agree');
        $this->post(route('kiosk.sign-in', $this->token), ['name' => 'Sam Supplier', 'host' => 'Helena Brandt'])->assertSessionHasNoErrors();
        $this->assertNull(Visitor::sole()->agreed_at);

        $this->actingAs(User::factory()->withPermissions('visitors.view')->create())->put(route('visitors.kiosk.agreement'), ['agreement_text' => 'x'])->assertForbidden();
    }
}
