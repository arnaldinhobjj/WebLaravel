<?php

namespace Tests\Feature;

use App\Models\Probation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProbationTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_start_a_probation_and_the_manager_reviews_extends_and_passes_it(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $hr = User::factory()->withPermissions('probation.view', 'probation.view_all', 'probation.edit')->create();
        $manager = User::factory()->withPermissions('probation.view', 'probation.edit')->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'started_on' => '2026-12-01', 'manager_id' => $manager->id]);

        $this->actingAs($hr)->post(route('probation.store'), ['user_id' => $sam->id, 'starts_on' => '2026-12-01', 'months' => 6])
            ->assertSessionHas('status', 'Probation started. Midpoint review due 2 Mar 2027; it ends 1 Jun 2027.');
        $probation = Probation::sole();
        $this->post(route('probation.store'), ['user_id' => $sam->id, 'starts_on' => '2026-12-01', 'months' => 6])
            ->assertSessionHasErrors(['user_id' => 'They already have a probation on file.'], errorBag: 'probation');

        $this->travelTo('2027-03-03 10:00:00');
        $this->actingAs($manager)->get(route('probation.index'))->assertOk()->assertSeeInOrder(['Sam Okafor', 'Midpoint review due since 2 Mar 2027']);
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'midpoint', 'held_on' => '2027-03-03', 'outcome' => 'passed', 'notes' => 'Fine'])
            ->assertSessionHasErrors(['outcome' => 'Pick an outcome for this kind of review.'], errorBag: 'review');
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'midpoint', 'held_on' => '2027-03-03', 'outcome' => 'concerns', 'notes' => 'Timekeeping slipping.'])
            ->assertSessionHas('status', 'Midpoint review saved.');
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'midpoint', 'held_on' => '2027-03-03', 'outcome' => 'on_track', 'notes' => 'Again'])
            ->assertSessionHasErrors(['stage' => 'The midpoint review is already done.'], errorBag: 'review');

        $this->travelTo('2027-06-02 10:00:00');
        $this->assertSame('overdue', $probation->fresh()->status());
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'final', 'held_on' => '2027-06-02', 'outcome' => 'extended', 'extended_to' => '2028-01-01', 'notes' => 'Needs longer.'])
            ->assertSessionHasErrors(['extended_to' => 'Probation can be extended by up to 6 months at a time.'], errorBag: 'review');
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'final', 'held_on' => '2027-06-02', 'outcome' => 'extended', 'extended_to' => '2027-09-01', 'notes' => 'Timekeeping better but not yet consistent.'])
            ->assertSessionHas('status', 'Probation extended to 1 Sep 2027.');
        $this->assertSame('on_track', $probation->fresh()->status());

        $this->travelTo('2027-08-25 10:00:00');
        $this->assertSame('final_due', $probation->fresh()->status());
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'final', 'held_on' => '2027-08-25', 'outcome' => 'passed', 'notes' => 'Consistent for three months.'])
            ->assertSessionHas('status', 'Sam Okafor passed their probation.');
        $probation->refresh();
        $this->assertSame(['passed', '2027-08-25'], [$probation->status(), $probation->closed_on->toDateString()]);
        $this->post(route('probation.reviews.store', $probation), ['stage' => 'final', 'held_on' => '2027-08-25', 'outcome' => 'failed', 'notes' => 'Changed my mind'])
            ->assertSessionHasErrors(['stage' => 'This probation has already finished.'], errorBag: 'review');
        $this->get(route('probation.index', ['tab' => 'closed']))->assertOk()->assertSeeInOrder(['Sam Okafor', 'Passed 25 Aug 2027']);
    }

    public function test_only_hr_and_the_manager_see_or_review_a_probation(): void
    {
        $manager = User::factory()->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $manager->id]);
        $probation = Probation::create(['user_id' => $sam->id, 'starts_on' => today(), 'midpoint_on' => today()->addMonths(3), 'ends_on' => today()->addMonths(6)]);
        $review = ['stage' => 'midpoint', 'held_on' => today()->toDateString(), 'outcome' => 'on_track', 'notes' => 'Going well'];

        $colleague = User::factory()->create();
        $this->actingAs($colleague)->get(route('probation.index'))->assertOk()->assertDontSee('Sam Okafor');
        $this->get(route('probation.show', $probation))->assertNotFound();
        $this->post(route('probation.reviews.store', $probation), $review)->assertNotFound();
        $this->post(route('probation.store'), ['user_id' => $colleague->id, 'starts_on' => today()->toDateString(), 'months' => 6])->assertForbidden();

        $this->actingAs($sam)->get(route('probation.show', $probation))->assertOk()->assertDontSee('Record a review');
        $this->post(route('probation.reviews.store', $probation), $review)->assertForbidden();

        $this->actingAs($manager)->get(route('probation.show', $probation))->assertOk()->assertSee('Record a review');
        $this->post(route('probation.reviews.store', $probation), $review)->assertSessionHasNoErrors();
        $this->assertSame(1, $probation->reviews()->count());
    }

    public function test_a_review_sent_while_someone_else_records_one_does_not_undo_theirs(): void
    {
        $manager = User::factory()->create();
        [$sam, $priya] = User::factory()->count(2)->create(['manager_id' => $manager->id])->all();
        $passed = Probation::create(['user_id' => $sam->id, 'starts_on' => today()->subMonths(6), 'midpoint_on' => today()->subMonths(3), 'ends_on' => today()]);
        $extended = Probation::create(['user_id' => $priya->id, 'starts_on' => today()->subMonths(6), 'midpoint_on' => today()->subMonths(3), 'ends_on' => today()]);
        // Someone else's review is saved just after this request has loaded the probation.
        $meanwhile = [$passed->id => ['outcome' => 'passed', 'closed_on' => today()->toDateString()], $extended->id => ['ends_on' => today()->addMonths(2)->toDateString()]];
        Probation::retrieved(function (Probation $loaded) use (&$meanwhile): void {
            if (isset($meanwhile[$loaded->id])) {
                Probation::whereKey($loaded->id)->toBase()->update($meanwhile[$loaded->id]);
                unset($meanwhile[$loaded->id]);
            }
        });

        $this->actingAs($manager)->post(route('probation.reviews.store', $passed), ['stage' => 'final', 'held_on' => today()->toDateString(), 'outcome' => 'failed', 'notes' => 'Not consistent.'])
            ->assertSessionHasErrors(['stage' => 'This probation has already finished.'], errorBag: 'review');
        $this->post(route('probation.reviews.store', $extended), ['stage' => 'final', 'held_on' => today()->toDateString(), 'outcome' => 'extended', 'extended_to' => today()->addMonth()->toDateString(), 'notes' => 'A month more.'])
            ->assertSessionHasErrors(['extended_to' => 'Someone else has just changed when it ends; reload the page.'], errorBag: 'review');

        $this->assertSame([], $meanwhile);
        $this->assertSame(['passed', 0], [$passed->fresh()->outcome, $passed->reviews()->count()]);
        $this->assertSame([today()->addMonths(2)->toDateString(), 0], [$extended->fresh()->ends_on->toDateString(), $extended->reviews()->count()]);
    }
}
