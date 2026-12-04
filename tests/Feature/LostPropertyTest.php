<?php

namespace Tests\Feature;

use App\Models\LostItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LostPropertyTest extends TestCase
{
    use RefreshDatabase;

    public function test_found_items_are_logged_returned_or_disposed_of_after_the_hold(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $anyone = User::factory()->withPermissions('lost_property.view', 'lost_property.create')->create();

        $this->actingAs($anyone)->post(route('lost-property.store'), ['description' => 'Blue rucksack', 'category' => 'bag', 'found_where' => 'Canteen', 'found_at' => '2026-12-04 09:15'])
            ->assertSessionHasNoErrors();
        $rucksack = LostItem::sole();
        $this->assertSame("Logged as {$rucksack->reference()}. Write that on its tag.", session('status'));
        $this->post(route('lost-property.store'), ['description' => 'x', 'category' => 'bag', 'found_at' => '2026-12-05 09:00'])->assertSessionHasErrors(['found_at' => 'It can’t be found in the future.']);
        $umbrella = LostItem::factory()->create(['description' => 'Black umbrella', 'found_at' => '2026-08-01 12:00']);

        $this->get(route('lost-property.index', ['q' => 'canteen']))->assertSee('Blue rucksack')->assertDontSee('Black umbrella');
        $this->get(route('lost-property.index', ['q' => $umbrella->reference()]))->assertSee('Black umbrella')->assertDontSee('Blue rucksack');
        $this->get(route('lost-property.index', ['tab' => 'overdue']))->assertSee('Black umbrella')->assertDontSee('Blue rucksack');
        $this->post(route('lost-property.close', $rucksack), ['outcome' => 'returned', 'returned_to' => 'Sam'])->assertForbidden();

        $security = User::factory()->withPermissions('lost_property.view', 'lost_property.edit')->create();
        $this->actingAs($security)->post(route('lost-property.close', $rucksack), ['outcome' => 'returned'])->assertSessionHasErrors(['returned_to' => 'Who collected it?']);
        $this->post(route('lost-property.close', $rucksack), ['outcome' => 'disposed'])->assertSessionHasErrors(['outcome' => 'It has to be kept until 4 Mar 2027.']);
        $this->post(route('lost-property.close', $rucksack), ['outcome' => 'returned', 'returned_to' => 'Sam Okafor', 'outcome_note' => 'Checked his badge'])
            ->assertSessionHas('status', "{$rucksack->reference()} went back to Sam Okafor.");
        $this->post(route('lost-property.close', $umbrella), ['outcome' => 'disposed'])->assertSessionHas('status', "{$umbrella->reference()} was disposed of.");

        $this->assertSame(['returned', 'disposed'], [$rucksack->fresh()->status, $umbrella->fresh()->status]);
        $this->get(route('lost-property.index'))->assertDontSee('Blue rucksack');
        $this->get(route('lost-property.index', ['tab' => 'returned']))->assertSee('Blue rucksack');
        $this->post(route('lost-property.close', $rucksack), ['outcome' => 'disposed'])->assertForbidden();
    }
}
