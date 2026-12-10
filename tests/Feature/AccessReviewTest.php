<?php

namespace Tests\Feature;

use App\Models\AccessReview;
use App\Models\AccessReviewEntry;
use App\Models\LeaverChecklist;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reviewer_decides_each_account_it_makes_the_changes_and_the_next_review_is_set_up(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $it = User::factory()->withPermissions('access_reviews.view', 'access_reviews.create', 'access_reviews.edit')->create();
        $reviewer = User::factory()->create(['name' => 'Helena Brandt']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan', 'email' => 'priya@fortvale.test']);
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'username' => 'tom.achebe']);
        LeaverChecklist::create(['user_id' => $tom->id, 'leaves_on' => '2026-11-30', 'created_by_id' => $it->id]);

        $this->actingAs($it)->post(route('access-reviews.store'), ['system' => 'Payroll', 'reviewer_id' => $reviewer->id, 'due_on' => '2026-12-24', 'repeat_every_months' => 6, 'accounts' => "\n  \n"])
            ->assertSessionHasErrors(['accounts' => 'Paste the accounts, one per line.']);
        $this->post(route('access-reviews.store'), ['system' => 'Payroll', 'reviewer_id' => $reviewer->id, 'due_on' => '2026-12-24', 'repeat_every_months' => 6,
            'accounts' => "PRIYA@fortvale.test, Admin\ntom.achebe\tRead only\nsvc-export, API\npriya@fortvale.test, Admin\n"])
            ->assertSessionHas('status', 'Review set up with 3 accounts.');
        $review = AccessReview::sole();
        $this->assertSame([['PRIYA@fortvale.test', $priya->id, 'Admin'], ['svc-export', null, 'API'], ['tom.achebe', $tom->id, 'Read only']],
            $review->entries->map(fn (AccessReviewEntry $entry): array => [$entry->account, $entry->user_id, $entry->access])->all());
        $this->assertSame('Review who has access to Payroll — 3 accounts. Keep, remove or change each one by 24 Dec.', $reviewer->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->sole());
        [$priyaEntry, $serviceEntry, $tomEntry] = $review->entries->all();

        // The reviewer opens it without any access review permission, and sees who has left.
        $this->actingAs($reviewer)->get(route('access-reviews.index'))->assertOk()->assertSee('Payroll');
        $this->get(route('access-reviews.show', $review))->assertOk()->assertSeeInOrder(['Who has access to Payroll', 'PRIYA@fortvale.test', 'Priya Natarajan', 'svc-export', 'No match', 'tom.achebe', 'Tom Achebe', 'left 30 Nov 2026']);
        $this->post(route('access-reviews.decide', $review), ['decisions' => [$priyaEntry->id => 'change', $tomEntry->id => 'remove'], 'notes' => [$priyaEntry->id => '']])
            ->assertSessionHasErrors(['decisions' => 'Say what to change for PRIYA@fortvale.test.'], errorBag: 'decide');
        $this->post(route('access-reviews.decide', $review), ['decisions' => [$priyaEntry->id => 'change', $tomEntry->id => 'remove'], 'notes' => [$priyaEntry->id => 'Read only is enough']])
            ->assertSessionHas('status', 'Saved 2 decisions.');
        $this->post(route('access-reviews.complete', $review))
            ->assertSessionHasErrors(['summary' => 'Before closing it: decide on 1 account. Remove or change access for 2 accounts.'], errorBag: 'complete');
        $this->post(route('access-reviews.action', [$review, $tomEntry]))->assertForbidden();
        $this->post(route('access-reviews.decide', $review), ['decisions' => [$serviceEntry->id => 'keep']])->assertSessionHas('status', 'Saved 1 decision.');

        $this->actingAs($it)->get(route('access-reviews.index'))->assertSeeInOrder(['Removals and changes to make', '2', 'Payroll', 'Helena Brandt', '3', '24 Dec 2026', '3 of 3 decided', '2 to make']);
        // What the Removed and Changed buttons send: the decision shown and when it was made.
        $shown = fn (AccessReviewEntry $entry): array => ['decision' => $entry->fresh()->decision, 'decided_at' => $entry->fresh()->decided_at?->format('Y-m-d H:i:s')];
        $this->get(route('access-reviews.show', $review))->assertSee('name="decision" value="remove"', false)->assertSee('name="decided_at" value="2026-12-10 10:00:00"', false);
        $this->post(route('access-reviews.action', [$review, $tomEntry]), $shown($tomEntry))->assertSessionHas('status', 'Removal for tom.achebe marked as done.');
        $this->post(route('access-reviews.action', [$review, $tomEntry]), $shown($tomEntry))->assertStatus(409);

        // IT opened the page before the reviewer changed what to do for Priya, so that click doesn't mark the new instructions done.
        $seen = $shown($priyaEntry);
        $this->travel(1)->minutes();
        $this->actingAs($reviewer)->post(route('access-reviews.decide', $review), ['decisions' => [$priyaEntry->id => 'change'], 'notes' => [$priyaEntry->id => 'Remove the Admin role only']])
            ->assertSessionHas('status', 'Saved 1 decision.');
        $this->actingAs($it)->post(route('access-reviews.action', [$review, $priyaEntry]), $seen)->assertStatus(409);
        $this->assertNull($priyaEntry->fresh()->actioned_at);
        $this->get(route('access-reviews.show', $review))->assertSee('name="access_after"', false);
        $this->post(route('access-reviews.action', [$review, $priyaEntry]), [...$shown($priyaEntry), 'entry' => $priyaEntry->id])
            ->assertSessionHasErrors(['access_after' => 'Say what access PRIYA@fortvale.test has now, so the next review starts from it.'], errorBag: 'action');
        // What IT typed comes back on Priya's row.
        $this->withSession(['_old_input' => ['entry' => (string) $priyaEntry->id, 'access_after' => 'Reports']])->get(route('access-reviews.show', $review))
            ->assertSeeInOrder(['PRIYA@fortvale.test', 'name="access_after"', 'value="Reports"', 'svc-export'], false);
        $this->assertNull($priyaEntry->fresh()->actioned_at);
        $this->post(route('access-reviews.action', [$review, $priyaEntry]), [...$shown($priyaEntry), 'access_after' => ' Reports only '])->assertSessionHas('status', 'Change for PRIYA@fortvale.test marked as done.');
        $this->get(route('access-reviews.show', $review))->assertSeeInOrder(['PRIYA@fortvale.test', 'Admin', 'now Reports only']);
        $this->post(route('access-reviews.action', [$review, $serviceEntry]), $shown($serviceEntry))->assertStatus(409);

        // A removal already made can't be undone by a later decision.
        $this->actingAs($reviewer)->post(route('access-reviews.decide', $review), ['decisions' => [$tomEntry->id => 'keep']])->assertSessionHas('status', 'Nothing changed.');
        $this->post(route('access-reviews.complete', $review), ['summary' => 'One leaver removed.'])->assertSessionHas('status', 'Review closed. The next one is due by 10 Jun 2027.');
        $this->post(route('access-reviews.complete', $review))->assertForbidden();

        $next = AccessReview::where('status', 'open')->sole();
        // The next review starts from the access Priya has after the change, not the Admin she had before it.
        $this->assertSame([['PRIYA@fortvale.test', 'Reports only'], ['svc-export', 'API']], $next->entries->map(fn (AccessReviewEntry $entry): array => [$entry->account, $entry->access])->all());
        $this->assertSame([null, null], $next->entries->pluck('decision')->all());
        $this->actingAs($it)->get(route('access-reviews.index', ['tab' => 'done']))->assertSeeInOrder(['Accounts removed this year', '1', 'Payroll', '10 Dec 2026', '1 removed']);
    }

    public function test_others_cannot_see_or_decide_a_review(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $review = AccessReview::create(['system' => 'HR drive', 'reviewer_id' => User::factory()->create()->id, 'due_on' => today()->addWeek(), 'status' => 'open']);
        $entry = $review->entries()->create(['account' => 'someone']);

        $this->actingAs(User::factory()->create())->get(route('access-reviews.index'))->assertOk()->assertDontSee('HR drive');
        $this->get(route('access-reviews.show', $review))->assertNotFound();
        $this->post(route('access-reviews.decide', $review), ['decisions' => [$entry->id => 'keep']])->assertNotFound();
        $this->post(route('access-reviews.store'), ['system' => 'X'])->assertForbidden();

        $this->actingAs(User::factory()->withPermissions('access_reviews.view')->create())->get(route('access-reviews.show', $review))->assertOk()->assertDontSee('Save decisions');
        $this->post(route('access-reviews.decide', $review), ['decisions' => [$entry->id => 'keep']])->assertForbidden();
    }
}
