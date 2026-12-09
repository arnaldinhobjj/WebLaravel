<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Thanks;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThanksTest extends TestCase
{
    use RefreshDatabase;

    public function test_colleagues_thank_each_other_and_the_most_thanked_are_shown(): void
    {
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($priya)->post(route('thanks.store'), ['to_id' => $sam->id, 'value' => 'extra_mile', 'message' => 'Fixed the dock door at 6am.'])
            ->assertSessionHas('status', 'Thanks sent to Sam Okafor.');
        $this->post(route('thanks.store'), ['to_id' => $priya->id, 'value' => 'teamwork', 'message' => 'Me!'])->assertSessionHasErrors(['to_id' => 'Thank someone else.']);
        $this->post(route('thanks.store'), ['to_id' => $tom->id, 'value' => 'teamwork'])->assertSessionHasErrors(['message' => 'Say what they did.']);
        $this->actingAs($tom)->post(route('thanks.store'), ['to_id' => $sam->id, 'value' => 'safety', 'message' => 'Spotted the loose racking.']);
        $this->post(route('thanks.store'), ['to_id' => $priya->id, 'value' => 'customers', 'message' => 'Calmed down an angry caller.']);

        $this->assertEqualsCanonicalizing(['Priya Natarajan thanked you for Going the extra mile', 'Tom Achebe thanked you for Working safely'], $sam->notifications->pluck('data.title')->all());
        $this->actingAs($sam)->get(route('thanks.index'))->assertOk()
            ->assertSee('thanked 2 times')
            ->assertSeeInOrder(['Most thanked this month', 'Sam Okafor', '2', 'Priya Natarajan', '1']);

        $first = Thanks::where('from_id', $priya->id)->sole();
        $this->delete(route('thanks.destroy', $first))->assertForbidden();
        $this->actingAs($priya)->delete(route('thanks.destroy', $first))->assertSessionHas('status', 'Removed.');
    }

    public function test_thanks_can_be_turned_off(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('thanks.index'))->assertForbidden();
    }
}
