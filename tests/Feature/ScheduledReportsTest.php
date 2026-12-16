<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\ReportSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScheduledReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_choose_the_reports_they_can_see_and_check_the_pdf(): void
    {
        $manager = User::factory()->withPermissions('reports.compliance', 'incidents.view')->create();

        $this->actingAs($manager)->get(route('reports.compliance'))->assertSee('Email me this');
        $this->get(route('reports.scheduled'))->assertOk()->assertSee('Compliance')->assertSee('name="reports[safety_week]"', false);
        $this->put(route('reports.scheduled.update'), ['reports' => ['compliance' => 'monthly', 'safety_week' => 'monthly']])->assertSessionHasErrors('reports.safety_week');
        $this->put(route('reports.scheduled.update'), ['reports' => ['compliance' => 'monthly', 'safety_week' => 'weekly', 'budget' => 'weekly']])
            ->assertSessionHas('status', 'Saved. Reports are emailed early in the morning.');
        $this->assertEqualsCanonicalizing(['compliance' => 'monthly', 'safety_week' => 'weekly'], ReportSubscription::pluck('frequency', 'report')->all());
        $this->put(route('reports.scheduled.update'), ['reports' => ['compliance' => '', 'safety_week' => 'weekly']]);
        $this->assertSame(['safety_week'], ReportSubscription::pluck('report')->all());

        $pdf = $this->get(route('reports.scheduled.preview', 'compliance'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('(Open incidents: 0. None high or critical.) Tj', $pdf);
        $this->get(route('reports.scheduled.preview', 'budget'))->assertNotFound();

        $this->actingAs(User::factory()->create())->get(route('reports.scheduled'))->assertSee('name="reports[expiring]"', false)->assertDontSee('name="reports[compliance]"', false);
        $this->get(route('reports.scheduled.preview', 'compliance'))->assertNotFound();
    }

    public function test_reports_go_out_on_mondays_and_the_first_once_and_stop_for_people_who_lose_access(): void
    {
        Mail::fake();
        $manager = User::factory()->withPermissions('reports.compliance', 'incidents.view')->create(['email' => 'sam@fortvale.test']);
        $leaver = User::factory()->withPermissions('reports.compliance')->create(['deactivated_at' => now()]);
        $moved = User::factory()->create();
        ReportSubscription::create(['user_id' => $manager->id, 'report' => 'compliance', 'frequency' => 'weekly']);
        ReportSubscription::create(['user_id' => $manager->id, 'report' => 'safety_week', 'frequency' => 'weekly']);
        $monthly = ReportSubscription::create(['user_id' => $manager->id, 'report' => 'expiring', 'frequency' => 'monthly']);
        ReportSubscription::create(['user_id' => $leaver->id, 'report' => 'compliance', 'frequency' => 'weekly']);
        ReportSubscription::create(['user_id' => $moved->id, 'report' => 'compliance', 'frequency' => 'weekly']);

        $this->travelTo('2026-12-15 06:45');
        $this->artisan('reports:send-scheduled')->expectsOutput('Sent 0 reports.');

        $this->travelTo('2026-12-21 06:45');
        $this->artisan('reports:send-scheduled')->expectsOutput('Sent 2 reports.');
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->hasTo('sam@fortvale.test')
            && $mail->emailSubject === 'Your report: Compliance report, 21 Dec 2026'
            && $mail->files[0]['name'] === 'compliance-2026-12-21.pdf' && $mail->files[0]['mime'] === 'application/pdf');
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail): bool => $mail->emailSubject === 'Your report: Safety week report, 21 Dec 2026');
        $this->assertSame([$manager->id], ReportSubscription::distinct()->pluck('user_id')->all());
        $this->assertNull($monthly->fresh()->last_sent_on);

        $this->artisan('reports:send-scheduled')->expectsOutput('Sent 0 reports.');

        $this->travelTo('2027-01-01 06:45');
        $this->artisan('reports:send-scheduled')->expectsOutput('Sent 1 report.');
        $this->assertSame('2027-01-01', $monthly->fresh()->last_sent_on->toDateString());
    }
}
