<?php

namespace Tests\Feature;

use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CleaningTest extends TestCase
{
    use RefreshDatabase;

    public function test_areas_are_signed_off_and_overdue_ones_are_flagged(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        $manager = User::factory()->withPermissions('cleaning.view', 'cleaning.log', 'cleaning.edit')->create(['name' => 'Ana Silva']);

        $this->actingAs($manager)->post(route('cleaning.areas.store'), ['name' => 'Canteen', 'frequency' => 'daily'])
            ->assertSessionHas('status', 'Added Canteen to the schedule.');
        $this->post(route('cleaning.areas.store'), ['name' => 'Canteen', 'frequency' => 'yearly'])
            ->assertSessionHasErrors(['name' => 'There is already an area with that name.', 'frequency']);
        $this->post(route('cleaning.areas.store'), ['name' => 'Stores office', 'frequency' => 'weekly'])->assertSessionHasNoErrors();
        $canteen = CleaningArea::where('name', 'Canteen')->sole();
        $office = CleaningArea::where('name', 'Stores office')->sole();

        $this->get(route('cleaning.index'))->assertOk()->assertSee('2 areas overdue');

        $this->post(route('cleaning.log', $canteen), ['note' => 'Bins emptied'])->assertSessionHas('status', 'Signed off Canteen.');
        $this->post(route('cleaning.log', $office))->assertSessionHasNoErrors();
        $this->get(route('cleaning.index'))->assertSee('All 2 areas up to date')->assertSee('Bins emptied')->assertSee('Ana Silva');
        $this->assertSame('2026-12-08', $canteen->fresh()->dueOn()->toDateString());
        $this->assertSame('2026-12-14', $office->fresh()->dueOn()->toDateString());

        $this->travelTo('2026-12-09 08:00:00');
        $this->get(route('cleaning.index'))->assertSee('1 area overdue')->assertSeeInOrder(['Canteen', 'Stores office']);

        $this->delete(route('cleaning.areas.destroy', $canteen))->assertSessionHas('status', 'Removed Canteen and its history.');
        $this->assertSame(1, CleaningLog::count());
    }

    public function test_everyone_can_sign_off_but_only_managers_change_the_schedule(): void
    {
        $area = CleaningArea::create(['name' => 'Canteen', 'frequency' => 'daily']);
        $cleaner = User::factory()->create();

        $this->actingAs($cleaner)->get(route('cleaning.index'))->assertOk()->assertDontSee('Add an area');
        $this->post(route('cleaning.log', $area))->assertSessionHasNoErrors();
        $this->post(route('cleaning.areas.store'), ['name' => 'Yard', 'frequency' => 'weekly'])->assertForbidden();
        $this->delete(route('cleaning.areas.destroy', $area))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('cleaning.index'))->assertForbidden();
    }
}
