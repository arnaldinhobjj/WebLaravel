<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrgChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_chart_shows_who_reports_to_whom_and_one_persons_team(): void
    {
        $helena = User::factory()->create(['name' => 'Helena Brandt', 'job_title' => 'Operations director']);
        $derek = User::factory()->create(['name' => 'Derek Lamar', 'manager_id' => $helena->id]);
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'manager_id' => $derek->id]);
        User::factory()->create(['name' => 'Priya Natarajan', 'manager_id' => $derek->id]);
        User::factory()->create(['name' => 'Zara Loner']);

        $this->actingAs($tom)->get(route('directory.org-chart'))->assertOk()
            ->assertSeeInOrder(['Helena Brandt', 'Operations director', '3 in their team', 'Derek Lamar', '2 in their team', 'Priya Natarajan', 'Tom Achebe', 'No manager or team set (1)', 'Zara Loner']);

        $this->get(route('directory.org-chart', ['person' => $derek->username]))->assertOk()
            ->assertSeeInOrder(['Derek Lamar’s team', 'Reports to:', 'Helena Brandt', 'Derek Lamar', 'Priya Natarajan', 'Tom Achebe'])
            ->assertDontSee('Zara Loner');
    }

    public function test_a_loop_left_in_old_data_still_shows_everyone_once(): void
    {
        $alex = User::factory()->create(['name' => 'Alex Moreno']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $alex->id]);
        $alex->update(['manager_id' => $sam->id]);

        $response = $this->actingAs(User::factory()->create())->get(route('directory.org-chart'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), '<strong>Sam Okafor</strong>'));
        $this->assertSame(1, substr_count($response->getContent(), '<strong>Alex Moreno</strong>'));
        $this->get(route('directory.org-chart', ['person' => $sam->username]))->assertOk()->assertSeeInOrder(['Reports to:', 'Alex Moreno']);
    }
}
