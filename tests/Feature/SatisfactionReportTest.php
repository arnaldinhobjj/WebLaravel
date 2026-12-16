<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SatisfactionReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ratings_are_summed_up_by_month_person_and_category(): void
    {
        $this->travelTo('2026-12-16 10:00:00');
        $ana = User::factory()->create(['name' => 'Ana Agent']);
        $rate = function (string $verdict, string $when, ?User $assignee = null, string $category = 'it', ?string $note = null): void {
            Ticket::factory()->create(['assignee_id' => $assignee?->id, 'category' => $category, 'status' => 'closed'])
                ->forceFill(['satisfaction' => $verdict, 'satisfaction_note' => $note, 'rated_at' => $when])->save();
        };

        $rate('good', '2026-12-02', $ana);
        $rate('good', '2026-12-03', $ana);
        $rate('poor', '2026-12-04', $ana, 'it', 'Took a week to fix');
        $rate('good', '2026-11-10', null, 'facilities');
        $rate('poor', '2026-01-10', $ana, 'it', 'Too old to count');

        $viewer = User::factory()->withPermissions('tickets.view', 'tickets.view_all')->create();
        $this->actingAs($viewer)->get(route('reports.satisfaction'))
            ->assertOk()
            ->assertSeeInOrder(['Rated good', '75%', 'of 4 ratings', 'Rated poor', '1'])
            ->assertSeeInOrder(['Nov 2026', '100% of 1', 'Dec 2026', '67% of 3'])
            ->assertSeeInOrder(['Ana Agent', '3', '2', '1', '67%'])
            ->assertSee('Took a week to fix')
            ->assertDontSee('Too old to count');

        $this->get(route('reports.satisfaction', ['months' => 12]))->assertSee('Too old to count');

        $this->actingAs(User::factory()->withPermissions('tickets.view')->create())->get(route('reports.satisfaction'))->assertForbidden();
    }
}
