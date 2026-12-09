<?php

namespace Tests\Feature;

use App\Models\DseAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DseTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_assess_their_workstation_and_reviewers_deal_with_issues(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $priya = User::factory()->withPermissions('dse.view', 'dse.create')->create(['name' => 'Priya Natarajan']);
        $reviewer = User::factory()->withPermissions('dse.view', 'dse.create', 'dse.edit')->create();
        $answers = array_fill_keys(array_keys(DseAssessment::QUESTIONS), 'yes');

        $this->actingAs($priya)->get(route('dse.index'))->assertOk()->assertSee('You haven’t done a DSE assessment yet.', false);
        $this->post(route('dse.store'), ['answers' => ['screen' => 'yes']])->assertSessionHasErrors(['answers' => 'Answer every question.']);
        $this->post(route('dse.store'), ['answers' => ['chair' => 'no', 'feet' => 'no'] + $answers])->assertSessionHasErrors('comments');
        $this->post(route('dse.store'), ['answers' => ['chair' => 'no', 'feet' => 'no'] + $answers, 'comments' => 'Chair lever broken; I’m short.'])
            ->assertSessionHas('status', 'Thanks — 2 issues sent for review.');
        $assessment = DseAssessment::sole();
        $this->assertSame(['chair', 'feet'], $assessment->issues);

        $this->get(route('dse.index'))->assertSee('the next is due 9 December 2027')->assertSee('2 issues awaiting review');
        $this->get(route('dse.index', ['tab' => 'review']))->assertOk()->assertDontSee('Mark reviewed');
        $this->post(route('dse.review', $assessment), ['review_note' => 'Mine'])->assertForbidden();

        $this->actingAs($reviewer)->get(route('dse.index', ['tab' => 'review']))->assertSee('Priya Natarajan')->assertSee('My chair adjusts and supports my lower back');
        $this->post(route('dse.review', $assessment), ['review_note' => ''])->assertSessionHasErrors(['review_note' => 'Say what was done.']);
        $this->post(route('dse.review', $assessment), ['review_note' => 'New chair and footrest ordered'])->assertSessionHas('status', 'Reviewed Priya Natarajan’s assessment.');
        $this->post(route('dse.review', $assessment), ['review_note' => 'Again'])->assertSessionHas('status', 'That assessment was already reviewed.');
        $this->assertSame(0, DseAssessment::awaitingReview()->count());

        $this->post(route('dse.store'), ['answers' => $answers])->assertSessionHas('status', 'Thanks — your workstation is all set. Next one due in a year.');
        $this->assertSame(0, DseAssessment::where('user_id', $reviewer->id)->sole()->issue_count);
    }
}
