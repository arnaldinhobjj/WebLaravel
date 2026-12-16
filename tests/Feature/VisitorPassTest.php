<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\User;
use App\Models\Visitor;
use App\Support\VisitorKiosk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VisitorPassTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        $this->travelTo('2026-12-16 09:00:00');
        $this->host = User::factory()->withPermissions('visitors.view', 'visitors.create', 'visitors.edit')->create(['name' => 'Helena Brandt', 'email' => 'helena@fortvale.test']);
    }

    public function test_registering_a_visitor_with_an_email_sends_their_pass(): void
    {
        $this->actingAs($this->host)->post(route('visitors.store'), [
            'name' => 'Jo ${{ secret }}', 'email' => 'Jo@Example.com', 'host_id' => $this->host->id, 'expected_at' => '2026-12-17T10:30', 'send_invite' => '1',
        ])->assertSessionHas('status', 'Jo ${{ secret }} is expected. We’ve emailed them their pass.');

        $visitor = Visitor::sole();
        $this->assertSame(Visitor::PASS_LENGTH, strlen($visitor->pass_code));
        $this->assertNotNull($visitor->invited_at);
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('jo@example.com')
            && str_contains($mail->text, 'Hi Jo ${{ secret }},')
            && str_contains($mail->text, 'Helena Brandt is expecting you on Thursday 17 December 2026 at 10:30.')
            && str_contains($mail->text, $visitor->pass_code)
            && $mail->link === route('visitor-pass.show', $visitor->pass_code));

        $this->post(route('visitors.invite', $visitor))->assertSessionHas('status', 'We’ve emailed Jo ${{ secret }} their pass.');
        Mail::assertSentCount(2);
        $this->assertSame($visitor->pass_code, $visitor->fresh()->pass_code);
    }

    public function test_no_pass_is_sent_without_an_email_or_when_they_are_already_here(): void
    {
        $this->actingAs($this->host)->post(route('visitors.store'), ['name' => 'No Email', 'send_invite' => '1']);
        $this->post(route('visitors.store'), ['name' => 'Walk In', 'email' => 'walk@example.com', 'send_invite' => '1', 'arrived_now' => '1']);

        $this->assertSame(0, Visitor::whereNotNull('pass_code')->count());
        Mail::assertNotSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('walk@example.com'));
    }

    public function test_the_pass_page_shows_the_visit_and_its_qr_code(): void
    {
        $visitor = Visitor::create(['name' => 'Jo Bloggs', 'host_id' => $this->host->id, 'expected_at' => '2026-12-16 10:00:00']);
        $code = $visitor->issuePass();

        $this->get(route('visitor-pass.show', $code))->assertOk()
            ->assertSee('Jo Bloggs')->assertSee('Helena Brandt')->assertSee('class="visitor-pass-qr"', false)
            ->assertSee(substr($code, 0, 5).'-'.substr($code, 5));
        $this->get('/visit/ABCDEFGHJK')->assertNotFound();

        $visitor->forceFill(['arrived_at' => now(), 'left_at' => now()])->save();
        $this->get(route('visitor-pass.show', $code))->assertOk()->assertSee('This visit is over')->assertDontSee('class="visitor-pass-qr"', false);
    }

    public function test_a_pass_signs_the_visitor_in_on_the_tablet(): void
    {
        $token = VisitorKiosk::makeToken();
        $visitor = Visitor::create(['name' => 'Jo Bloggs', 'host_id' => $this->host->id, 'expected_at' => '2026-12-16 10:00:00']);
        $code = $visitor->issuePass();

        $this->post(route('kiosk.pass', $token), ['code' => 'NOPE-NOPE-1'])->assertSessionHasErrors('code', null, 'pass');
        $this->assertFalse($visitor->fresh()->isOnSite());

        $typed = strtolower(substr($code, 0, 5).'-'.substr($code, 5));
        $this->post(route('kiosk.pass', $token), ['code' => $typed])
            ->assertRedirect(route('kiosk.show', $token))
            ->assertSessionHas('status', 'Welcome, Jo Bloggs. We’ve told Helena Brandt you’re here.');
        $this->assertTrue($visitor->fresh()->isOnSite());
        $this->assertSame('Jo Bloggs is at reception', $this->host->notifications()->sole()->data['title']);

        $this->post(route('kiosk.pass', $token), ['code' => $code])->assertSessionHas('status', 'Welcome back, Jo Bloggs. You’re already signed in.');
        $this->assertSame(1, $this->host->notifications()->count());

        $this->actingAs($this->host)->get(route('visitors.index', ['view' => 'all', 'q' => $code]))->assertSee('Jo Bloggs');
    }
}
