<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 10:00:00');
    }

    public function test_the_month_shows_due_tickets_visitors_and_my_shifts(): void
    {
        $me = User::factory()->withPermissions('tickets.view_all', 'visitors.view', 'shifts.view')->create();
        $other = User::factory()->create();
        Ticket::factory()->create(['subject' => 'Fix the gate', 'due_on' => '2026-12-15']);
        Ticket::factory()->create(['subject' => 'Already done', 'due_on' => '2026-12-15', 'status' => 'resolved']);
        Ticket::factory()->create(['subject' => 'Next year', 'due_on' => '2027-01-20']);
        Visitor::factory()->create(['name' => 'Jo Lindqvist', 'expected_at' => '2026-12-15 14:00:00']);
        Shift::factory()->create(['user_id' => $me->id, 'starts_at' => '2026-12-15 06:00', 'ends_at' => '2026-12-15 14:00', 'position' => 'Gate']);
        Shift::factory()->create(['user_id' => $other->id, 'starts_at' => '2026-12-16 06:00', 'ends_at' => '2026-12-16 14:00', 'position' => 'Someone else’s']);

        $this->actingAs($me)->get(route('calendar.index'))->assertOk()
            ->assertSee('December 2026')
            ->assertSeeInOrder(['Shift · Gate', '06:00–14:00', '14:00', 'Jo Lindqvist', 'Fix the gate'])
            ->assertDontSee('Already done')->assertDontSee('Next year')->assertDontSee('Someone else');

        $this->get(route('calendar.index', ['month' => '2027-01']))->assertSee('January 2027')->assertSee('Next year');
        $this->get(route('calendar.index', ['month' => 'nonsense']))->assertSee('December 2026');
    }

    public function test_each_kind_only_shows_to_people_allowed_to_see_it(): void
    {
        Tag::everyone()->update(['permissions' => ['tickets.view']]);
        $requester = User::factory()->create();
        Ticket::factory()->create(['subject' => 'Mine', 'due_on' => '2026-12-15', 'requester_id' => $requester->id]);
        Ticket::factory()->create(['subject' => 'Not mine', 'due_on' => '2026-12-15']);
        Visitor::factory()->create(['name' => 'Jo Lindqvist', 'expected_at' => '2026-12-15 14:00:00']);

        $this->actingAs($requester)->get(route('calendar.index'))->assertOk()
            ->assertSee('Mine')->assertDontSee('Not mine')->assertDontSee('Jo Lindqvist')->assertDontSee('My shifts');
    }
}
