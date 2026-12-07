<?php

namespace Tests\Feature;

use App\Models\CorrectiveAction;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionTemplate;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InspectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_items_are_copied_answered_and_finished(): void
    {
        $manager = User::factory()->withPermissions('inspections.view', 'inspections.create', 'inspections.edit')->create();

        $this->actingAs($manager)->post(route('inspections.templates.store'), [
            'name' => 'First aid kit', 'items_text' => "- Kit in its place\n\n1. Seal intact\nSeal intact\nNothing out of date",
        ])->assertSessionHas('status', 'Added the checklist “First aid kit” with 3 items.');
        $template = InspectionTemplate::sole();
        $this->assertSame(['Kit in its place', 'Seal intact', 'Nothing out of date'], $template->items);

        $this->post(route('inspections.store'), ['inspection_template_id' => $template->id, 'location' => 'Canteen'])->assertRedirect();
        $inspection = Inspection::sole();

        $this->put(route('inspections.templates.update', $template), ['name' => 'First aid kit', 'items_text' => 'Only one item now'])->assertSessionHasNoErrors();
        $this->assertSame(3, $inspection->items()->count());

        [$first, $second, $third] = $inspection->items()->get()->all();
        $this->put(route('inspections.update', $inspection), ['items' => [$first->id => ['result' => 'pass'], $second->id => ['result' => 'fail']]])
            ->assertSessionHas('status', 'Saved. Finish it once every item has an answer.');
        $this->assertNull($inspection->fresh()->completed_at);

        $this->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => [$first->id => ['result' => 'pass'], $second->id => ['result' => 'fail']]])
            ->assertSessionHasErrors(["items.{$second->id}.note" => 'Say what was wrong.', "items.{$third->id}.result" => 'Answer this one.']);

        $this->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => [
            $first->id => ['result' => 'pass'], $second->id => ['result' => 'fail', 'note' => 'Seal broken'], $third->id => ['result' => 'na'],
        ]])->assertSessionHas('status', 'Finished with 1 item failed. Raise an action for each so it gets fixed.');

        $this->put(route('inspections.update', $inspection), ['items' => [$second->id => ['result' => 'pass']]])->assertForbidden();
        $this->assertSame(InspectionItem::FAIL, $second->fresh()->result);

        $this->get(route('inspections.index', ['tab' => 'failed']))->assertOk()->assertSee('1 failed');
    }

    public function test_failed_items_raise_corrective_actions(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('inspections.view', 'inspections.create', 'inspections.edit')->create();
        $owner = User::factory()->create(['name' => 'Sam Okafor']);
        $inspection = Inspection::start(InspectionTemplate::factory()->create(['name' => 'Warehouse walk']), $manager);
        [$passed, $failed] = $inspection->items()->get()->all();
        $passed->update(['result' => 'pass']);
        $failed->update(['result' => 'fail', 'note' => 'Expired']);
        $inspection->update(['completed_at' => now()]);

        $this->actingAs($manager)->post(route('inspections.items.actions.store', $passed), ['title' => 'Nope', 'owner_id' => $owner->id, 'due_on' => '2026-12-14'])->assertStatus(422);
        $this->post(route('inspections.items.actions.store', $failed), ['title' => 'Replace the extinguisher', 'owner_id' => $owner->id, 'due_on' => '2026-12-14'])
            ->assertRedirect(route('inspections.show', $inspection)."#item-{$failed->id}");

        $action = CorrectiveAction::sole();
        $this->assertSame($failed->id, $action->inspection_item_id);
        $this->assertSame("Inspection #{$inspection->id}: Warehouse walk", $action->sourceLabel());
        $this->get(route('inspections.show', $inspection))->assertOk()->assertSee('Replace the extinguisher')->assertSee('Due 14 Dec 2026');

        $this->actingAs($owner)->get(route('corrective-actions.index'))->assertOk()->assertSee('Replace the extinguisher')->assertSee('Inspection #'.$inspection->id);
        $this->post(route('corrective-actions.done', $action), ['done_note' => 'Swapped'])->assertSessionHasNoErrors();
    }

    public function test_only_the_inspector_or_a_manager_answers_and_others_cannot_see(): void
    {
        $inspector = User::factory()->withPermissions('inspections.view', 'inspections.create')->create();
        $colleague = User::factory()->withPermissions('inspections.view', 'inspections.create')->create();
        $inspection = Inspection::start(InspectionTemplate::factory()->create(), $inspector);
        $item = $inspection->items()->first();

        $this->actingAs($colleague)->get(route('inspections.show', $inspection))->assertOk()->assertDontSee('Save and finish');
        $this->put(route('inspections.update', $inspection), ['items' => [$item->id => ['result' => 'pass']]])->assertForbidden();
        $this->get(route('inspections.templates'))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('inspections.index'))->assertForbidden();
    }
}
