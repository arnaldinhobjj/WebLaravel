<?php

namespace Tests\Feature;

use App\Models\OnboardingChecklist;
use App\Models\OnboardingTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->withPermissions('onboarding.view', 'onboarding.edit')->create(['name' => 'Helena Brandt']);
    }

    public function test_a_starter_gets_the_standard_list_and_tasks_are_ticked_off(): void
    {
        $starter = User::factory()->create(['name' => 'Nia Clarke']);
        $this->actingAs($this->manager())->post(route('onboarding.store'), ['user_id' => $starter->id, 'starts_on' => '2026-12-14'])
            ->assertSessionHasErrors(['user_id' => 'Add some tasks to the standard list first.']);

        $this->post(route('onboarding.tasks.store'), ['title' => 'Order a laptop'])->assertSessionHasNoErrors();
        $this->post(route('onboarding.tasks.store'), ['title' => 'Book the site induction']);
        $this->post(route('onboarding.tasks.store'), ['title' => 'Order a laptop'])->assertSessionHasErrorsIn('task', ['title' => 'That task is already on the list.']);

        $this->post(route('onboarding.store'), ['user_id' => $starter->id, 'starts_on' => '2026-12-14'])->assertSessionHas('status', 'Started a checklist for Nia Clarke.');
        $this->post(route('onboarding.store'), ['user_id' => $starter->id, 'starts_on' => '2026-12-14'])->assertSessionHasErrors(['user_id' => 'They already have a checklist.']);
        $checklist = OnboardingChecklist::sole();
        $this->assertSame(['Order a laptop', 'Book the site induction'], $checklist->items->pluck('title')->all());

        // Later changes to the standard list leave existing checklists alone.
        $this->delete(route('onboarding.tasks.destroy', OnboardingTask::where('title', 'Order a laptop')->sole()));
        $this->assertSame(2, $checklist->items()->count());

        [$laptop, $induction] = $checklist->items->all();
        $this->post(route('onboarding.toggle', [$checklist, $laptop]))->assertSessionHas('status', 'Done: Order a laptop.');
        $this->assertSame('Helena Brandt', $laptop->fresh()->doneBy->name);
        $this->get(route('onboarding.index'))->assertSee('1 of 2');
        $this->post(route('onboarding.toggle', [$checklist, $induction]));
        $this->get(route('onboarding.index'))->assertSee('all 2 tasks done');
        $this->post(route('onboarding.toggle', [$checklist, $laptop]))->assertSessionHas('status', 'Not done yet: Order a laptop.');
        $this->assertNull($laptop->fresh()->done_at);

        $other = OnboardingChecklist::create(['user_id' => User::factory()->create()->id, 'starts_on' => today()]);
        $this->post(route('onboarding.toggle', [$other, $laptop]))->assertNotFound();
    }

    public function test_onboarding_is_for_people_managers(): void
    {
        $this->actingAs(User::factory()->create())->get(route('onboarding.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('onboarding.view')->create())->get(route('onboarding.index'))->assertOk()->assertDontSee('Start checklist');
    }
}
