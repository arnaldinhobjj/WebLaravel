<?php

namespace Tests\Feature;

use App\Models\PolicyDocument;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_confirm_policies_and_a_new_version_asks_again(): void
    {
        $writer = User::factory()->withPermissions('policies.view', 'policies.create', 'policies.edit')->create(['name' => 'Helena Brandt']);
        $tom = User::factory()->withPermissions('policies.view')->create(['name' => 'Tom Achebe']);

        $this->actingAs($writer)->post(route('policies.store'), ['title' => 'Lone working', 'body' => "Check in every 4 hours.\n\nCarry a radio."])->assertRedirect();
        $policy = PolicyDocument::sole();
        $this->assertSame(1, $policy->version);

        $this->actingAs($tom)->get(route('policies.index'))->assertOk()->assertSee('Read and confirm');
        $this->assertSame(1, PolicyDocument::toConfirmBy($tom)->count());
        $this->post(route('policies.confirm', $policy), ['version' => 1])->assertSessionHas('status', 'Thanks. You confirmed “Lone working”, version 1.');
        $this->assertSame(0, PolicyDocument::toConfirmBy($tom)->count());

        $this->actingAs($writer)->put(route('policies.update', $policy), ['title' => 'Lone working', 'summary' => 'Working alone on site', 'body' => "Check in every 4 hours.  \r\n\r\nCarry a radio."])
            ->assertSessionHas('status', 'Saved. The text didn’t change, so nobody needs to confirm again.');
        $this->assertSame(1, $policy->fresh()->version);

        $this->put(route('policies.update', $policy), ['title' => 'Lone working', 'body' => "Check in every 2 hours.\n\nCarry a radio.", 'changes' => 'Check in every 2 hours'])
            ->assertSessionHas('status', 'Published version 2. Everyone it is for will be asked to confirm it again.');
        $this->get(route('policies.show', $policy))->assertOk()->assertSeeInOrder(['Version 2: 0 of 2 confirmed', 'Not confirmed yet', 'Helena Brandt', 'Tom Achebe']);

        $this->actingAs($tom)->get(route('policies.show', $policy))->assertOk()->assertSee('You confirmed version 1')->assertSee('Check in every 2 hours');
        $this->assertSame(1, PolicyDocument::toConfirmBy($tom)->count());
        $this->post(route('policies.confirm', $policy), ['version' => 1])->assertStatus(409);
        $this->post(route('policies.confirm', $policy), ['version' => 2])->assertSessionHasNoErrors();
        $this->get(route('policies.show', [$policy, 'version' => 1]))->assertOk()->assertSee('Check in every 4 hours.')->assertSee('This is version 1');
    }

    public function test_tagged_policies_are_only_for_people_with_the_tag(): void
    {
        $security = Tag::factory()->create(['name' => 'Security']);
        $guard = User::factory()->withPermissions('policies.view')->create();
        $guard->tags()->attach($security);
        $clerk = User::factory()->withPermissions('policies.view')->create();
        $policy = new PolicyDocument(['title' => 'Key handling', 'tag_id' => $security->id]);
        $policy->publish('Never lend a master key.', null, $guard);

        $this->actingAs($clerk)->get(route('policies.show', $policy))->assertNotFound();
        $this->post(route('policies.confirm', $policy), ['version' => 1])->assertNotFound();
        $this->get(route('policies.index'))->assertOk()->assertDontSee('Key handling');
        $this->actingAs($guard)->get(route('policies.index'))->assertOk()->assertSee('Key handling');
        $this->post(route('policies.update', $policy))->assertStatus(405);
        $this->put(route('policies.update', $policy), ['title' => 'x', 'body' => 'y'])->assertForbidden();
    }
}
