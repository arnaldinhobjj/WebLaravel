<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickSwitcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_lists_matching_pages_the_person_may_open_first(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $reception = User::factory()->withPermissions('visitors.view')->create();

        $this->actingAs($reception)->getJson(route('find', ['q' => 'visit']))->assertOk()
            ->assertJsonPath('groups.0.label', 'Pages')
            ->assertJsonPath('groups.0.items.0.title', 'Visitors')
            ->assertJsonPath('groups.0.items.0.url', route('visitors.index'));

        $this->get(route('dashboard'))->assertOk()->assertSee('data-quick-switcher', false);

        $this->actingAs(User::factory()->create())->getJson(route('find', ['q' => 'visit']))
            ->assertOk()->assertJsonMissing(['title' => 'Visitors']);
    }
}
