<?php

namespace Tests\Feature;

use App\Models\OnCallWeek;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnCallTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_rota_shows_who_is_on_call_and_tells_them(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $manager = User::factory()->withPermissions('on_call.view', 'on_call.edit')->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($manager)->get(route('on-call.index'))->assertOk()->assertSee('Nobody is on call this week');

        // Any day in the week puts them on for that Monday to Sunday.
        $this->post(route('on-call.assign'), ['week_starting' => '2026-12-10', 'user_id' => $sam->id, 'phone' => '07700 900123'])
            ->assertSessionHas('status', 'Sam Okafor is on call 7 Dec to 13 Dec.');
        $this->assertSame('You are on call 7 Dec to 13 Dec', $sam->notifications->sole()->data['title']);
        $this->assertSame('Sam Okafor', OnCallWeek::current()->user->name);

        $this->post(route('on-call.assign'), ['week_starting' => '2026-12-07', 'user_id' => $sam->id, 'phone' => '07700 900999']);
        $this->assertCount(1, $sam->fresh()->notifications);
        $this->post(route('on-call.assign'), ['week_starting' => '2026-12-07', 'user_id' => $tom->id]);
        $this->assertSame(1, OnCallWeek::count());
        $this->post(route('on-call.assign'), ['week_starting' => '2026-11-30', 'user_id' => $tom->id])->assertSessionHasErrors(['week_starting' => 'Past weeks can’t be changed.']);

        $this->actingAs($sam)->get(route('on-call.index'))->assertSee('Tom Achebe')->assertDontSee('Choose…');
        $this->post(route('on-call.assign'), ['week_starting' => '2026-12-14', 'user_id' => $sam->id])->assertForbidden();
    }
}
