<?php

namespace Tests\Feature;

use App\Models\Suggestion;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_post_and_vote_and_the_most_wanted_come_first(): void
    {
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create();

        $this->actingAs($tom)->post(route('suggestions.store'), ['title' => 'Bike shelter', 'body' => 'Bikes get soaked.'])
            ->assertSessionHas('status', 'Thanks, “Bike shelter” is in the box.');
        $this->post(route('suggestions.store'), ['title' => 'Better coffee', 'body' => 'Please.', 'anonymous' => '1'])->assertSessionHasNoErrors();
        $this->post(route('suggestions.store'), ['title' => 'No body'])->assertSessionHasErrors(['body' => 'Say a little more about the idea.']);
        $coffee = Suggestion::where('title', 'Better coffee')->sole();
        $this->assertNull($coffee->user_id);

        $this->post(route('suggestions.vote', $coffee))->assertSessionHas('status', 'Vote added.');
        $this->actingAs($sam)->post(route('suggestions.vote', $coffee))->assertSessionHasNoErrors();
        $this->post(route('suggestions.vote', $coffee))->assertSessionHas('status', 'Vote taken back.');
        $this->post(route('suggestions.vote', $coffee));
        $this->assertSame(2, $coffee->voters()->count());

        $this->get(route('suggestions.index'))->assertOk()
            ->assertSeeInOrder(['Better coffee', 'Anonymous', 'Bike shelter', 'Tom Achebe'])
            ->assertSee('aria-pressed="true"', false)->assertDontSee('Answer</summary>', false);
    }

    public function test_managers_answer_and_the_author_is_told(): void
    {
        $tom = User::factory()->create();
        $manager = User::factory()->withPermissions('suggestions.view', 'suggestions.create', 'suggestions.edit')->create(['name' => 'Helena Brandt']);
        $shelter = Suggestion::create(['user_id' => $tom->id, 'title' => 'Bike shelter', 'body' => 'Bikes get soaked.']);
        $anonymous = Suggestion::create(['title' => 'Better coffee', 'body' => 'Please.']);

        $this->actingAs($manager)->post(route('suggestions.respond', $shelter), ['status' => 'declined'])
            ->assertSessionHasErrors(['response' => 'Say why it is not going ahead.']);
        $this->post(route('suggestions.respond', $shelter), ['status' => 'planned', 'response' => 'Quote booked for January.'])
            ->assertSessionHas('status', '“Bike shelter” is now Planned.');
        $this->post(route('suggestions.respond', $anonymous), ['status' => 'done'])->assertSessionHasNoErrors();

        $this->assertSame('Your suggestion “Bike shelter”: Planned', $tom->notifications->sole()->data['title']);
        $this->assertSame('Quote booked for January.', $tom->notifications->sole()->data['detail']);
        $this->get(route('suggestions.index', ['tab' => 'closed']))->assertSee('Better coffee')->assertDontSee('Bike shelter');
        $this->actingAs($tom)->post(route('suggestions.vote', $anonymous))->assertStatus(422);
        $this->post(route('suggestions.respond', $shelter), ['status' => 'done'])->assertForbidden();
    }

    public function test_others_cannot_see_the_box(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('suggestions.index'))->assertForbidden();
    }
}
