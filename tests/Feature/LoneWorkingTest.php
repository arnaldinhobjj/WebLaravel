<?php

namespace Tests\Feature;

use App\Models\LoneWorkSession;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoneWorkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_lone_worker_checks_in_and_a_missed_check_in_is_flagged_to_monitors(): void
    {
        $this->travelTo('2026-12-09 18:00:00');
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $monitor = User::factory()->withPermissions('lone_working.view', 'lone_working.create', 'lone_working.monitor')->create();

        $this->actingAs($sam)->post(route('lone-working.start'), ['location' => 'Plant room', 'finish_at' => '21:00', 'check_every_minutes' => 60])
            ->assertSessionHas('status', 'Stay safe. Check in by 19:00.');
        $this->post(route('lone-working.start'), ['location' => 'Roof', 'finish_at' => '21:00', 'check_every_minutes' => 60])
            ->assertSessionHasErrors(['location' => 'You are already working alone; finish that first.']);
        $session = LoneWorkSession::sole();

        $this->travelTo('2026-12-09 18:50:00');
        $this->post(route('lone-working.check-in', $session))->assertSessionHas('status', 'Checked in. Next check-in by 19:50.');

        $this->travelTo('2026-12-09 20:00:00');
        $this->assertTrue($session->fresh()->isOverdue());
        $this->actingAs($monitor)->get(route('lone-working.index'))->assertOk()->assertSee('Sam Okafor')->assertSee('Overdue since 19:50');
        $this->post(route('lone-working.check-in', $session))->assertForbidden();
        $this->post(route('lone-working.finish', $session))->assertSessionHasErrors(['note' => 'Say how you checked they are safe.']);
        $this->post(route('lone-working.finish', $session), ['note' => 'Phoned, phone was in his locker'])->assertSessionHas('status', 'Marked Sam Okafor as safe.');
        $this->actingAs($sam)->post(route('lone-working.finish', $session))->assertSessionHas('status', 'That session had already finished.');
        $this->get(route('lone-working.index'))->assertSee('Start working alone')->assertSee('Phoned, phone was in his locker');
    }

    public function test_a_finish_time_after_midnight_is_tomorrow_and_others_cannot_see_everyone(): void
    {
        $this->travelTo('2026-12-09 22:00:00');
        $tom = User::factory()->create();
        $this->actingAs($tom)->post(route('lone-working.start'), ['location' => 'Gatehouse', 'finish_at' => '02:00', 'check_every_minutes' => 120])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-10 02:00', LoneWorkSession::sole()->expected_end_at->format('Y-m-d H:i'));
        $this->post(route('lone-working.finish', LoneWorkSession::sole()));

        $this->post(route('lone-working.start'), ['location' => 'Gatehouse', 'finish_at' => '21:00', 'check_every_minutes' => 60])
            ->assertSessionHasErrors(['finish_at' => 'Lone working sessions can last up to 14 hours.']);

        LoneWorkSession::create(['user_id' => User::factory()->create(['name' => 'Helena Brandt'])->id, 'location' => 'Lab', 'started_at' => now(), 'expected_end_at' => now()->addHour(), 'last_check_in_at' => now()]);
        $this->get(route('lone-working.index'))->assertDontSee('Helena Brandt');

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('lone-working.index'))->assertForbidden();
    }
}
