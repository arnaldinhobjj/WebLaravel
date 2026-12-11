<?php

namespace Tests\Feature;

use App\Models\OneToOne;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppraisalTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_writes_up_meetings_and_the_person_adds_their_notes(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'started_on' => '2025-12-01', 'manager_id' => $manager->id]);

        $this->actingAs($manager)->get(route('appraisals.index'))->assertOk()->assertSeeInOrder(['Sam Okafor', 'None yet', 'Appraisal overdue since 1 Dec 2026']);

        $this->post(route('appraisals.store', $sam), ['kind' => 'appraisal', 'held_on' => '2026-12-10', 'manager_notes' => 'Great first year.'])
            ->assertSessionHasErrors(['rating' => 'Give an overall rating for the appraisal.'], errorBag: 'meeting');
        $this->post(route('appraisals.store', $sam), ['kind' => 'one_to_one', 'held_on' => '2026-12-10', 'rating' => 'meeting', 'manager_notes' => 'Catch-up'])
            ->assertSessionHasErrors(['rating' => 'Only appraisals have a rating.'], errorBag: 'meeting');
        $this->post(route('appraisals.store', $sam), ['kind' => 'appraisal', 'held_on' => '2026-12-10', 'rating' => 'exceeding', 'manager_notes' => 'Great first year.'])
            ->assertSessionHas('status', 'Appraisal saved. The next one is due 10 Dec 2027.');
        $this->post(route('appraisals.store', $sam), ['kind' => 'one_to_one', 'held_on' => '2026-12-10', 'manager_notes' => 'Agreed a course.', 'next_on' => '2027-01-07'])
            ->assertSessionHas('status', 'One-to-one saved. Next one 7 Jan 2027.');

        $this->actingAs($sam)->get(route('appraisals.show', $sam))->assertOk()->assertSee('Exceeding expectations')->assertSee('Save your notes')->assertDontSee('Write up a meeting');
        $meeting = OneToOne::where('kind', 'one_to_one')->sole();
        $this->patch(route('appraisals.notes.update', $meeting), ['report_notes' => 'I’d like the forklift course too.'])->assertSessionHas('status', 'Your notes were saved.');
        $this->post(route('appraisals.store', $sam), ['kind' => 'one_to_one', 'held_on' => '2026-12-10', 'manager_notes' => 'Self review'])->assertForbidden();

        $this->travelTo('2027-01-08 10:00:00');
        $this->actingAs($manager)->get(route('appraisals.show', $sam))->assertOk()
            ->assertSee('I’d like the forklift course too.')->assertSee('Next was due 7 Jan 2027');
    }

    public function test_only_the_person_their_manager_and_hr_see_their_meetings(): void
    {
        $manager = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $manager->id]);
        $meeting = OneToOne::create(['user_id' => $sam->id, 'manager_id' => $manager->id, 'kind' => 'one_to_one', 'held_on' => today(), 'manager_notes' => 'Private notes']);

        $colleague = User::factory()->create();
        $this->actingAs($colleague)->get(route('appraisals.show', $sam))->assertNotFound();
        $this->post(route('appraisals.store', $sam), ['kind' => 'one_to_one', 'held_on' => today()->toDateString(), 'manager_notes' => 'x'])->assertNotFound();
        $this->patch(route('appraisals.notes.update', $meeting), ['report_notes' => 'Not mine'])->assertForbidden();
        $this->get(route('appraisals.index', ['tab' => 'all']))->assertOk()->assertDontSee('Sam Okafor');

        $hr = User::factory()->withPermissions('appraisals.view', 'appraisals.view_all')->create();
        $this->actingAs($hr)->get(route('appraisals.index', ['tab' => 'all']))->assertOk()->assertSeeInOrder(['Sam Okafor', 'Priya Natarajan']);
        $this->get(route('appraisals.show', $sam))->assertOk()->assertSee('Private notes')->assertSee('Write up a meeting');
        $this->assertNull($meeting->fresh()->report_notes);
    }

    public function test_a_follow_up_agreed_at_an_appraisal_counts_as_the_next_one_to_one(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'started_on' => '2025-12-01', 'manager_id' => $manager->id]);
        $jo = User::factory()->create(['name' => 'Jo Price', 'started_on' => '2025-12-01', 'manager_id' => $manager->id]);
        OneToOne::create(['user_id' => $sam->id, 'manager_id' => $manager->id, 'kind' => 'appraisal', 'held_on' => '2026-10-01', 'rating' => 'meeting', 'manager_notes' => 'Good year.', 'next_on' => '2026-11-01']);
        OneToOne::create(['user_id' => $jo->id, 'manager_id' => $manager->id, 'kind' => 'one_to_one', 'held_on' => '2026-09-01', 'manager_notes' => 'Catch-up', 'next_on' => '2026-10-01']);
        OneToOne::create(['user_id' => $jo->id, 'manager_id' => $manager->id, 'kind' => 'appraisal', 'held_on' => '2026-11-20', 'rating' => 'meeting', 'manager_notes' => 'Good year.', 'next_on' => '2027-01-15']);

        $this->assertSame(['overdue', 'ok'], [OneToOne::oneToOneStatus($sam->fresh()), OneToOne::oneToOneStatus($jo->fresh())]);
        $this->actingAs($manager)->get(route('appraisals.index'))->assertOk()
            ->assertSeeInOrder(['Sam Okafor', 'Next was due 1 Nov 2026', 'Jo Price', '1 Sep 2026', 'Next 15 Jan 2027']);
    }
}
