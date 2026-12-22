<?php

namespace Tests\Feature;

use App\Models\Ladder;
use App\Models\PressureSystem;
use App\Models\Tag;
use App\Models\User;
use App\Support\QrLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrLabelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // By default everyone sees most registers; here only ladders and tickets.
        Tag::everyone()->update(['permissions' => ['ladders.view', 'tickets.create']]);
    }

    public function test_labels_can_be_printed_for_registers_people_may_see(): void
    {
        $person = User::factory()->create();
        Ladder::create(['reference' => 'LAD-01', 'kind' => 'stepladder', 'location' => 'Goods in', 'inspect_months' => 6]);
        Ladder::create(['reference' => 'LAD-02', 'kind' => 'stepladder', 'inspect_months' => 6, 'retired_on' => '2026-01-01']);

        $this->actingAs($person)->get(route('qr.labels.index'))->assertOk()
            ->assertSee(route('qr.labels.show', 'ladders'))->assertDontSee(route('qr.labels.show', 'pressure'));
        $this->get(route('qr.labels.show', 'ladders'))->assertOk()
            ->assertSee('LAD-01')->assertSee('Goods in')->assertDontSee('LAD-02')
            ->assertSee('<svg', false);
        $this->get(route('qr.labels.show', 'pressure'))->assertForbidden();
        $this->get(route('qr.labels.show', 'nothing'))->assertNotFound();
    }

    public function test_long_registers_are_split_into_pages_so_every_label_can_be_printed(): void
    {
        $count = QrLabels::PER_PAGE + 1;
        Ladder::insert(collect(range(1, $count))->map(fn (int $number): array => [
            'reference' => sprintf('LAD-%04d', $number), 'kind' => 'stepladder', 'inspect_months' => 6, 'created_at' => now(), 'updated_at' => now(),
        ])->all());
        $this->actingAs(User::factory()->create());

        $this->get(route('qr.labels.show', 'ladders'))->assertOk()
            ->assertSee("{$count} labels")->assertSee('LAD-0001')->assertDontSee(sprintf('LAD-%04d', $count))
            ->assertSee(route('qr.labels.show', ['type' => 'ladders', 'page' => 2]));
        $this->get(route('qr.labels.show', ['type' => 'ladders', 'page' => 2]))->assertOk()
            ->assertSee(sprintf('LAD-%04d', $count))->assertDontSee('LAD-0001')
            ->assertSee("Showing {$count}–{$count}");
    }

    public function test_scanning_a_label_opens_the_item_or_reports_a_fault(): void
    {
        $compressor = PressureSystem::create(['reference' => 'PS-7', 'name' => 'Compressor', 'kind' => 'compressor', 'safe_limit_bar' => 10, 'exam_months' => 24]);
        $scan = route('qr.scan', ['type' => 'pressure', 'id' => $compressor->id]);

        // Someone who can't see the register can report a fault but only learns the item's number.
        $reference = QrLabels::TYPES['pressure']['label']." item #{$compressor->id}";
        $this->actingAs(User::factory()->create())->get($scan)
            ->assertOk()->assertSee($reference)->assertDontSee('PS-7')->assertDontSee('Compressor')
            ->assertSee('Report a fault')->assertDontSee('Open the record')
            ->assertSee(e(route('tickets.create', ['subject' => "Fault: {$reference}"], false)), false);

        $engineer = User::factory()->withPermissions('pressure.view', 'tickets.create')->create();
        $this->actingAs($engineer)->get($scan)->assertSee('PS-7 · Compressor')
            ->assertSee('Open the record')->assertSee(route('pressure.show', $compressor))
            ->assertSee(e(route('tickets.create', ['subject' => 'Fault: PS-7 · Compressor'], false)), false);

        $this->get(route('qr.scan', ['type' => 'pressure', 'id' => 999]))->assertNotFound();
        $this->get(route('qr.scan', ['type' => 'nothing', 'id' => $compressor->id]))->assertNotFound();
    }
}
