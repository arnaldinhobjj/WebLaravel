<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DueDateReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_owners_and_equipment_managers_are_reminded_once_per_milestone(): void
    {
        $this->travelTo('2026-12-04 07:00:00');
        $owner = User::factory()->create(['name' => 'Alex Morgan']);
        $holder = User::factory()->create(['name' => 'Tom Achebe']);
        $manager = User::factory()->withPermissions('equipment.view', 'equipment.edit')->create();
        $bystander = User::factory()->create();

        $cleaning = Contract::factory()->create(['title' => 'Cleaning agreement', 'owner_id' => $owner->id, 'ends_on' => '2027-01-10', 'notice_days' => 30]);
        Contract::factory()->create(['title' => 'Lift service', 'owner_id' => $owner->id, 'ends_on' => '2027-03-01', 'notice_days' => 30]);
        $drill = Equipment::factory()->create(['name' => 'Cordless drill', 'asset_tag' => 'FV-0042', 'assigned_to_id' => $holder->id, 'warranty_ends_on' => '2026-12-15']);
        Equipment::factory()->create(['status' => 'retired', 'warranty_ends_on' => '2026-12-15']);

        $this->artisan('reminders:send')->expectsOutput('Sent 3 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertSame(['Give notice on Cleaning agreement by 11 Dec 2026 if you want it to end'], $owner->notifications->pluck('data.title')->all());
        $this->assertSame("The warranty on {$drill->label()} ends 15 Dec 2026", $holder->notifications->sole()->data['title']);
        $this->assertCount(1, $manager->notifications);
        $this->assertCount(0, $bystander->notifications);

        $this->actingAs($owner)->get(route('notifications.index'))->assertSee('Give notice on Cleaning agreement')->assertSee('1 unread reminder,');
        $reminder = $owner->notifications->sole();
        $this->get(route('notifications.open', $reminder->id))->assertRedirect(route('contracts.show', $cleaning, false));
        $this->assertNotNull($reminder->fresh()->read_at);
        $this->get(route('notifications.open', $holder->notifications->sole()->id))->assertNotFound();

        $this->travelTo('2026-12-11 07:00:00');
        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.');
        $this->assertSame('Today is the last day to give notice on Cleaning agreement', $owner->fresh()->unreadNotifications->sole()->data['title']);
        $this->post(route('notifications.read-all'))->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $owner->unreadNotifications()->count());
    }
}
