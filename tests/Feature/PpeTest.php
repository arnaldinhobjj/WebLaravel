<?php

namespace Tests\Feature;

use App\Models\PpeIssue;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PpeTest extends TestCase
{
    use RefreshDatabase;

    public function test_issues_get_a_replace_by_date_and_due_ones_are_flagged(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('ppe.view', 'ppe.create', 'ppe.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($manager)->post(route('ppe.store'), ['user_id' => $tom->id, 'kind' => 'boots', 'description' => 'Dewalt', 'size' => '9', 'quantity' => 1, 'issued_on' => '2026-01-01'])
            ->assertSessionHas('status', 'Issued Safety boots (Dewalt) · size 9 to Tom Achebe.');
        $boots = PpeIssue::sole();
        $this->assertSame('2027-01-01', $boots->replace_by->toDateString());

        $this->post(route('ppe.store'), ['user_id' => $tom->id, 'kind' => 'gloves', 'quantity' => 5, 'issued_on' => '2026-08-01'])->assertSessionHasNoErrors();
        $this->post(route('ppe.store'), ['user_id' => $tom->id, 'kind' => 'other', 'quantity' => 1, 'issued_on' => '2026-12-01', 'replace_by' => '2026-11-01'])
            ->assertSessionHasErrors(['replace_by' => 'Replace it after it was issued.']);
        $this->post(route('ppe.store'), ['user_id' => $tom->id, 'kind' => 'hard_hat', 'quantity' => 1, 'issued_on' => '2026-12-08'])->assertSessionHasErrors('issued_on');

        $this->get(route('ppe.index'))->assertOk()->assertSeeInOrder(['Gloves × 5', 'Overdue 1 Nov 2026', 'Safety boots (Dewalt)', 'Due 1 Jan 2027']);

        $this->post(route('ppe.replace', $boots))->assertSessionHas('status', 'Replaced Safety boots (Dewalt) · size 9 for Tom Achebe; next due 7 Dec 2027.');
        $this->assertSame('2026-12-07', $boots->fresh()->returned_on->toDateString());
        $this->post(route('ppe.replace', $boots))->assertStatus(422);
        $this->assertSame(3, PpeIssue::count());
        $this->assertSame(1, PpeIssue::dueForReplacement()->count());

        $this->get(route('ppe.person', $tom))->assertOk()->assertSeeInOrder(['Has now', 'Safety boots', 'History', 'Safety boots (Dewalt) · size 9', '7 Dec 2026']);
    }

    public function test_people_see_their_own_ppe_but_not_others(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $tom = User::factory()->create();
        $sam = User::factory()->create();
        PpeIssue::create(['user_id' => $tom->id, 'kind' => 'hi_vis', 'quantity' => 1, 'issued_on' => today()]);

        $this->actingAs($tom)->get(route('ppe.person', $tom))->assertOk()->assertSee('Hi-vis vest or jacket')->assertDontSee('Issue PPE');
        $this->get(route('ppe.person', $sam))->assertForbidden();
        $this->get(route('ppe.index'))->assertForbidden();
        $this->post(route('ppe.store'), ['user_id' => $tom->id, 'kind' => 'gloves', 'quantity' => 1, 'issued_on' => today()->toDateString()])->assertForbidden();
    }
}
