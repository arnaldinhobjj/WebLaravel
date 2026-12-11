<?php

namespace Tests\Feature;

use App\Models\LegalRequirement;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_requirements_are_kept_and_evaluated_on_a_cycle(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $officer = User::factory()->withPermissions('legal.view', 'legal.create', 'legal.edit')->create();
        $derek = User::factory()->withPermissions('legal.view')->create(['name' => 'Derek Lamar']);
        $reader = User::factory()->withPermissions('legal.view')->create();

        $this->actingAs($officer)->post(route('legal.store'), ['title' => '', 'area' => 'health_safety', 'applies_how' => '', 'evaluate_every_months' => 12])
            ->assertSessionHasErrors(['title' => 'Name the law or regulation.', 'applies_how' => 'Say how it applies to us and what it makes us do.']);
        $this->post(route('legal.store'), ['title' => 'Control of Substances Hazardous to Health Regulations 2002', 'area' => 'health_safety', 'applies_how' => 'Cleaning chemicals and diesel: assessments, safety data sheets and health surveillance.', 'owner_id' => $derek->id, 'evaluate_every_months' => 12])
            ->assertSessionHas('status', 'Added to the register. Record its first evaluation.');
        $this->post(route('legal.store'), ['title' => 'Waste (England and Wales) Regulations 2011', 'area' => 'environment', 'applies_how' => 'Waste hierarchy and duty of care for collected waste.', 'evaluate_every_months' => 6]);
        [$coshh, $waste] = LegalRequirement::orderBy('id')->get()->all();

        $this->get(route('legal.index'))->assertOk()->assertSeeInOrder(['Not fully compliant', '0', 'Evaluations due', '2', 'Control of Substances', 'Health and safety', 'Derek Lamar', 'Never', '10 Dec 2026']);
        $this->get(route('legal.index', ['area' => 'environment']))->assertSee('Waste (England')->assertDontSee('Control of Substances');

        $this->actingAs($derek)->post(route('legal.evaluate', $coshh), ['evaluated_on' => '2026-12-09', 'result' => 'partly'])
            ->assertSessionHasErrors(['note' => 'Say where it falls short and what’s being done about it.'], errorBag: 'evaluate');
        $this->post(route('legal.evaluate', $coshh), ['evaluated_on' => '2026-12-09', 'result' => 'partly', 'note' => 'Two data sheets out of date; replacements requested.'])
            ->assertSessionHas('status', 'Evaluation recorded. Next one due by 9 Dec 2027.');
        $this->post(route('legal.evaluate', $waste), ['evaluated_on' => '2026-12-09', 'result' => 'compliant'])->assertForbidden();
        $this->actingAs($reader)->post(route('legal.evaluate', $coshh), ['evaluated_on' => '2026-12-09', 'result' => 'compliant'])->assertForbidden();

        $this->actingAs($officer)->post(route('legal.evaluate', $waste), ['evaluated_on' => '2026-12-10', 'result' => 'compliant'])->assertSessionHas('status', 'Evaluation recorded. Next one due by 10 Jun 2027.');
        $this->get(route('legal.index'))->assertSeeInOrder(['Not fully compliant', '1', 'Evaluations due', '0', 'Control of Substances', 'Partly compliant', '9 Dec 2026', '9 Dec 2027', 'Waste (England', 'Compliant', '10 Jun 2027']);
        $this->get(route('legal.show', $coshh))->assertSeeInOrder(['Every 1 year', '9 Dec 2026', 'Partly compliant', 'Two data sheets out of date', 'Derek Lamar']);

        $this->put(route('legal.update', $waste), ['title' => 'Waste (England and Wales) Regulations 2011', 'area' => 'environment', 'applies_how' => 'Waste hierarchy and duty of care.', 'evaluate_every_months' => 12])->assertSessionHas('status', 'Saved.');
        $this->assertSame('10 Dec 2027', $waste->fresh()->evaluationDueOn()->format('j M Y'));
    }

    public function test_the_register_needs_permission_to_read_and_change(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $requirement = LegalRequirement::create(['title' => 'Equality Act 2010', 'area' => 'employment', 'applies_how' => 'Recruitment and adjustments.', 'evaluate_every_months' => 12]);

        $this->actingAs(User::factory()->create())->get(route('legal.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('legal.view')->create())->get(route('legal.show', $requirement))->assertOk()->assertDontSee('Record an evaluation');
        $this->get(route('legal.edit', $requirement))->assertForbidden();
        $this->get(route('legal.create'))->assertForbidden();
    }
}
