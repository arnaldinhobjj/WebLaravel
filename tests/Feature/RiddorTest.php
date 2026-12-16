<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiddorTest extends TestCase
{
    use RefreshDatabase;

    private User $investigator;

    private Incident $incident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.edit')->create();
        $this->incident = Incident::factory()->create(['title' => 'Fall from ladder', 'occurred_at' => '2026-12-14 15:00:00', 'owner_id' => $this->investigator->id]);
    }

    public function test_an_investigator_flags_a_reportable_incident_and_records_the_report(): void
    {
        $this->actingAs($this->investigator)->get(route('incidents.show', $this->incident))->assertOk()->assertSee('Report to HSE (RIDDOR)?');

        $this->put(route('incidents.riddor.update', $this->incident), ['riddor_category' => 'specified_injury'])
            ->assertRedirect(route('incidents.show', $this->incident).'#riddor');
        $this->incident->refresh();
        $this->assertTrue($this->incident->riddorIsOutstanding());
        $this->assertSame('2026-12-24', $this->incident->riddorDueOn()->toDateString());
        $this->get(route('incidents.show', $this->incident))->assertSee('Thursday 24 December')->assertSee(Incident::RIDDOR_REPORT_URL);
        $this->get(route('incidents.index'))->assertSee('RIDDOR report due 24 Dec');

        $this->put(route('incidents.riddor.update', $this->incident), ['riddor_category' => 'specified_injury', 'riddor_reported_on' => '2026-12-17'])->assertSessionHasErrors('riddor_reported_on');
        $this->put(route('incidents.riddor.update', $this->incident), ['riddor_category' => 'specified_injury', 'riddor_reported_on' => '2026-12-15', 'riddor_reference' => 'HSE-123']);
        $this->assertFalse($this->incident->fresh()->riddorIsOutstanding());
        $this->get(route('incidents.index'))->assertDontSee('RIDDOR report');

        $this->put(route('incidents.riddor.update', $this->incident), ['riddor_category' => 'none', 'riddor_reference' => 'kept?']);
        $this->assertSame([null, null], [$this->incident->fresh()->riddor_reported_on, $this->incident->fresh()->riddor_reference]);
        $this->assertSame([
            'marked it as reportable under RIDDOR: A specified injury to a worker',
            'recorded the RIDDOR report (A specified injury to a worker)',
            'marked it as not reportable under RIDDOR',
        ], $this->incident->notes()->orderBy('id')->pluck('change')->all());

        $this->actingAs(User::factory()->withPermissions('incidents.view', 'incidents.view_all')->create())
            ->put(route('incidents.riddor.update', $this->incident), ['riddor_category' => 'death'])->assertForbidden();
    }

    public function test_the_investigator_is_reminded_before_the_report_is_due_and_when_it_is_late(): void
    {
        $this->incident->update(['riddor_category' => 'over_seven_day']);
        $this->travelTo('2026-12-27 07:00:00');
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame('RIDDOR report due 29 Dec: #'.$this->incident->id.' Fall from ladder', $this->investigator->notifications()->sole()->data['title']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame(1, $this->investigator->notifications()->count());

        $this->travelTo('2026-12-30 07:00:00');
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame('RIDDOR report overdue since 29 Dec: #'.$this->incident->id.' Fall from ladder', $this->investigator->notifications()->latest('created_at')->first()->data['title']);
    }
}
