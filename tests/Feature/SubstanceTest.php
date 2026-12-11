<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Models\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubstanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_safety_lead_adds_a_substance_with_its_data_sheet_and_reviews_it(): void
    {
        Storage::fake('files');
        $this->travelTo('2026-12-07 10:00:00');
        $lead = User::factory()->withPermissions('substances.view', 'substances.create', 'substances.edit', 'substances.delete')->create();
        $reader = User::factory()->withPermissions('substances.view')->create();

        $this->actingAs($lead)->post(route('substances.store'), ['name' => 'Degreaser', 'stored_at' => 'Chemical store'])
            ->assertSessionHasErrors(['hazards' => 'Tick at least one hazard; anything without one doesn’t belong in this register.']);
        $this->post(route('substances.store'), ['name' => 'Degreaser', 'stored_at' => 'Chemical store', 'hazards' => ['harmful', 'radioactive']])->assertSessionHasErrors('hazards.1');
        $this->post(route('substances.store'), [
            'name' => 'Degreaser', 'supplier' => 'Arrow Chemicals', 'stored_at' => 'Chemical store', 'hazards' => ['harmful', 'environment'],
            'controls' => 'Nitrile gloves', 'reviewed_on' => '2025-11-30',
        ])->assertSessionHasNoErrors();
        $degreaser = Substance::sole();
        $this->assertSame(['harmful', 'environment'], $degreaser->hazards);
        $this->assertSame('overdue', $degreaser->reviewState());

        $this->post(route('attachments.store', ['substance', $degreaser->id]), ['files' => [UploadedFile::fake()->createWithContent('degreaser-sds.pdf', "%PDF-1.4\n%sds")]])->assertSessionHasNoErrors();
        $sheet = StoredFile::where('attachable_type', 'substance')->sole();

        $this->actingAs($reader)->get(route('substances.index', ['tab' => 'review']))->assertOk()->assertSee('Degreaser')->assertSee('Overdue');
        $this->get(route('substances.index', ['hazard' => 'corrosive']))->assertOk()->assertDontSee('Arrow Chemicals');
        $this->get(route('substances.index', ['hazard' => 'environment']))->assertOk()->assertSee('Arrow Chemicals');
        $this->get(route('substances.show', $degreaser))->assertOk()->assertSee('degreaser-sds.pdf')->assertSee('Nitrile gloves')->assertDontSee('Reviewed today');
        $this->get(route('files.download', $sheet))->assertOk();
        $this->post(route('attachments.store', ['substance', $degreaser->id]), ['files' => [UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n%x")]])->assertForbidden();
        $this->post(route('substances.reviewed', $degreaser))->assertForbidden();

        $this->actingAs($lead)->post(route('substances.reviewed', $degreaser))->assertSessionHas('status', 'Marked Degreaser as reviewed today. Next review by 7 Dec 2027.');
        $this->assertNull($degreaser->fresh()->reviewState());
        $this->get(route('substances.index', ['tab' => 'review']))->assertOk()->assertSee('No reviews due in the next 30 days.');

        $this->post(route('substances.archive', $degreaser));
        $this->get(route('substances.index', ['tab' => 'archived']))->assertOk()->assertSee('Degreaser');
        $this->post(route('substances.reviewed', $degreaser))->assertStatus(422);

        $this->delete(route('substances.destroy', $degreaser))->assertRedirect(route('substances.index'));
        $this->assertSame(0, Substance::count());
        $this->assertSoftDeleted($sheet);
    }

    public function test_reviews_due_within_30_days_or_never_done_are_listed(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Substance::factory()->create(['name' => 'Due soon', 'reviewed_on' => '2025-12-20']);
        Substance::factory()->create(['name' => 'Never', 'reviewed_on' => null]);
        Substance::factory()->create(['name' => 'Fine', 'reviewed_on' => '2026-02-01']);
        Substance::factory()->create(['name' => 'Gone', 'reviewed_on' => null, 'archived_at' => now()]);

        $this->assertSame(['Never', 'Due soon'], Substance::reviewDue()->orderByRaw('reviewed_on is not null')->orderBy('reviewed_on')->pluck('name')->all());
    }

    public function test_a_review_falling_due_on_the_last_day_of_the_window_is_listed(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Substance::factory()->create(['name' => 'Due in 30 days', 'reviewed_on' => '2026-01-06']);
        Substance::factory()->create(['name' => 'Due in 31 days', 'reviewed_on' => '2026-01-07']);

        $this->assertSame(['Due in 30 days'], Substance::reviewDue()->pluck('name')->all());
    }
}
