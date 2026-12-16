<?php

namespace Tests\Feature;

use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InspectionFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->withPermissions('inspections.view', 'inspections.create', 'inspections.edit')->create();
    }

    public function test_follow_ups_are_asked_only_after_the_answer_that_needs_them(): void
    {
        $this->actingAs($this->manager)->post(route('inspections.templates.store'), [
            'name' => 'Fire doors', 'items_text' => "Door closes fully\n> Photo of the gap taken\n> Reported to facilities\nSigns in place\n> pass: Sign is the new style\nGlass intact\n> Photo of the gap taken",
        ])->assertSessionHasNoErrors();
        $template = InspectionTemplate::sole();
        $this->assertCount(7, $template->items);

        $this->post(route('inspections.store'), ['inspection_template_id' => $template->id]);
        $inspection = Inspection::sole();
        $items = $inspection->items()->get()->keyBy('question');
        [$door, $photo, $reported, $signs, $style] = $inspection->items()->get()->all();
        $this->assertSame([$door->id, 'fail'], [$photo->parent_id, $photo->show_when]);
        $this->assertSame([$signs->id, 'pass'], [$style->parent_id, $style->show_when]);
        $this->assertNull($items['Glass intact']->parent_id);

        $this->get(route('inspections.show', $inspection))->assertOk()
            ->assertSee('data-follow-up-of="'.$door->id.'" data-show-when="fail"  hidden', false);

        // The door passes, so its follow-ups aren't needed (and any answer to them is dropped).
        $answers = [$door->id => ['result' => 'pass'], $photo->id => ['result' => 'pass'], $signs->id => ['result' => 'pass'], $style->id => ['result' => 'na'], $items['Glass intact']->id => ['result' => 'pass']];
        $this->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => $answers])->assertSessionHasNoErrors();

        $this->assertNotNull($inspection->fresh()->completed_at);
        $this->assertNull($photo->fresh()->result);
        $this->assertSame('na', $style->fresh()->result);
        $this->get(route('inspections.show', $inspection))->assertSee('Sign is the new style')->assertDontSee('Reported to facilities');
    }

    public function test_a_failed_item_needs_its_follow_ups_answered(): void
    {
        $template = InspectionTemplate::create(['name' => 'Ladders', 'items' => ['Feet in good order', '> Ladder taken out of use']]);
        $this->actingAs($this->manager)->post(route('inspections.store'), ['inspection_template_id' => $template->id]);
        [$feet, $outOfUse] = Inspection::sole()->items()->get()->all();

        $this->put(route('inspections.update', Inspection::sole()), ['finish' => 1, 'items' => [$feet->id => ['result' => 'fail', 'note' => 'Worn']]])
            ->assertSessionHasErrors(["items.{$outOfUse->id}.result" => 'Answer this one.']);
    }

    public function test_a_checklist_cannot_start_with_a_follow_up(): void
    {
        $this->actingAs($this->manager)->post(route('inspections.templates.store'), ['name' => 'Bad', 'items_text' => "> Orphan\nItem"])
            ->assertSessionHasErrors(['items_text' => 'A follow-up (a line starting with >) needs an item above it.']);
    }
}
