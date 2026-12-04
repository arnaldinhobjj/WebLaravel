<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcements_reach_their_audience_until_read(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $author = User::factory()->withPermissions('announcements.view', 'announcements.create')->create(['name' => 'Alex Morgan']);
        $security = Tag::create(['name' => 'Security', 'permissions' => []]);
        $guard = User::factory()->withPermissions('announcements.view')->create(['name' => 'Derek Lamar']);
        $guard->tags()->attach($security);
        $gatehouse = Department::create(['name' => 'Gatehouse']);
        $gatehouse->tags()->attach($security);
        $nightGuard = User::factory()->withPermissions('announcements.view')->create(['name' => 'Jo Lindqvist', 'department_id' => $gatehouse->id]);
        $office = User::factory()->withPermissions('announcements.view')->create(['name' => 'Sam Okafor']);

        $this->actingAs($author)->post(route('announcements.store'), ['title' => 'New radio channel', 'body' => 'Use channel 4 from Monday.', 'tag_id' => $security->id])
            ->assertSessionHas('status', 'Posted to People tagged Security.');
        $radio = Announcement::sole();
        $this->post(route('announcements.store'), ['title' => 'Old news', 'body' => 'x', 'expires_on' => '2026-12-01'])->assertSessionHasErrors('expires_on');
        $this->post(route('announcements.store'), ['title' => 'Fire drill on Thursday', 'body' => 'At 11:00, everyone out to the car park.', 'expires_on' => '2026-12-10'])->assertSessionHasNoErrors();

        $this->actingAs($guard)->get(route('dashboard'))->assertSee('New radio channel')->assertSee('Fire drill on Thursday')->assertSee('<span class="nav-badge">2</span>', false);
        $this->actingAs($office)->get(route('dashboard'))->assertDontSee('New radio channel')->assertSee('Fire drill on Thursday');
        $this->get(route('announcements.show', $radio))->assertNotFound();

        $this->actingAs($guard)->post(route('announcements.read', $radio))->assertSessionHas('status', 'Marked “New radio channel” as read.');
        $this->get(route('dashboard'))->assertDontSee(route('announcements.show', $radio));
        $this->get(route('announcements.show', $radio))->assertOk()->assertDontSee('Read by');

        $this->actingAs($author)->get(route('announcements.show', $radio))->assertSee('Read by 1 of 2')->assertSee('Jo Lindqvist')->assertDontSee('Sam Okafor');

        $this->travelTo('2026-12-11 10:00:00');
        $this->actingAs($office)->get(route('dashboard'))->assertDontSee('Fire drill on Thursday');
        $this->get(route('announcements.index'))->assertDontSee('Fire drill on Thursday');
        $this->get(route('announcements.edit', $radio))->assertForbidden();
        $this->post(route('announcements.store'), ['title' => 'x', 'body' => 'y'])->assertForbidden();
    }
}
