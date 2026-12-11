<?php

namespace Tests\Feature;

use App\Models\Skill;
use App\Models\User;
use App\Models\UserSkill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_skills_are_rated_and_ones_too_few_can_cover_are_flagged(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $admin = User::factory()->withPermissions('skills.view', 'skills.edit')->create(['name' => 'Derek Lamar']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($admin)->post(route('skills.store'), ['name' => 'Reach truck', 'category' => 'Warehouse'])->assertSessionHas('status', 'Added the skill Reach truck.');
        $this->post(route('skills.store'), ['name' => 'Reach truck'])->assertSessionHasErrors(['name' => 'There is already a skill with that name.'], errorBag: 'skill');
        $this->post(route('skills.store'), ['name' => 'Payroll run', 'category' => 'Office']);
        [$truck, $payroll] = Skill::orderBy('id')->get()->all();

        $this->put(route('skills.person.save', $tom), ['levels' => [$truck->id => 4, $payroll->id => 1]])->assertSessionHas('status', 'Saved 2 changes.');
        $this->put(route('skills.person.save', $sam), ['levels' => [$truck->id => 3, 999 => 4]])->assertSessionHas('status', 'Saved 1 change.');
        $this->put(route('skills.person.save', $sam), ['levels' => [$truck->id => 9]])->assertSessionHasErrors('levels.'.$truck->id);

        $this->actingAs($tom)->get(route('skills.index'))->assertOk()
            ->assertSeeInOrder(['Fewer than 2 can do on their own', 'Payroll run', 'Payroll run', 'Office', '0 on their own', 'Reach truck', 'Warehouse', '2 on their own', 'Sam Okafor', 'Tom Achebe'])
            ->assertDontSee('New skill');
        $this->get(route('skills.index', ['category' => 'Office']))->assertOk()->assertSee('Payroll run')->assertDontSee('Reach truck');
        $this->get(route('skills.person', $tom))->assertOk()->assertSeeInOrder(['Payroll run', '1 · Learning', '10 Dec 2026 by Derek Lamar', 'Reach truck', '4 · Can teach others']);

        $this->travelTo('2026-12-20 09:00:00');
        $this->actingAs($admin)->put(route('skills.person.save', $tom), ['levels' => [$truck->id => 4, $payroll->id => '']])->assertSessionHas('status', 'Saved 1 change.');
        $this->assertSame([[$truck->id, 4, '2026-12-10']], UserSkill::whereBelongsTo($tom)->get()->map(fn (UserSkill $rating): array => [$rating->skill_id, $rating->level, $rating->assessed_on->toDateString()])->all());
    }

    public function test_managers_rate_their_own_team_and_only_editors_change_skills(): void
    {
        $manager = User::factory()->create();
        $report = User::factory()->create(['manager_id' => $manager->id]);
        $other = User::factory()->create();
        $skill = Skill::create(['name' => 'Goods in booking']);

        $this->actingAs($manager)->get(route('skills.person', $report))->assertOk()->assertSee('name="levels['.$skill->id.']"', false);
        $this->put(route('skills.person.save', $report), ['levels' => [$skill->id => 3]])->assertSessionHas('status', 'Saved 1 change.');
        $this->put(route('skills.person.save', $other), ['levels' => [$skill->id => 3]])->assertForbidden();
        $this->put(route('skills.person.save', $manager), ['levels' => [$skill->id => 4]])->assertForbidden();
        $this->post(route('skills.store'), ['name' => 'Forklift'])->assertForbidden();
        $this->delete(route('skills.destroy', $skill))->assertForbidden();

        $this->actingAs($report)->get(route('skills.person', $report))->assertOk()
            ->assertSee('3 · Can do on their own')->assertDontSee('name="levels['.$skill->id.']"', false);
    }
}
