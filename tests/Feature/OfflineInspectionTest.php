<?php

namespace Tests\Feature;

use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineInspectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * public/js/offline-forms.js sends answers kept without signal as JSON
     * requests, and needs a 422 with the reason when they can't be saved.
     */
    public function test_answers_can_be_kept_offline_and_sent_later(): void
    {
        $inspector = User::factory()->withPermissions('inspections.view', 'inspections.create')->create();
        $inspection = Inspection::start(InspectionTemplate::factory()->create(['name' => 'Warehouse walk']), $inspector);
        [$first, $second] = $inspection->items()->get()->all();

        $this->actingAs($inspector)->get(route('inspections.show', $inspection))->assertSee('data-offline-form="Warehouse walk answers"', false);

        $this->postJson(route('inspections.update', $inspection), ['_method' => 'PUT', 'finish' => 1, 'items' => [$first->id => ['result' => 'pass']]])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$second->id}.result" => 'Answer this one.']);

        $this->postJson(route('inspections.update', $inspection), ['_method' => 'PUT', 'items' => [$first->id => ['result' => 'pass', 'note' => 'Checked offline']]])
            ->assertRedirect(route('inspections.show', $inspection));
        $this->assertSame('Checked offline', $first->fresh()->note);
    }
}
