<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\CorrectiveAction;
use App\Models\Equipment;
use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FireExtinguisher;
use App\Models\Parcel;
use App\Models\PpeIssue;
use App\Models\Substance;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Vehicle;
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

    public function test_training_actions_and_supplier_certificates_are_reminded(): void
    {
        $this->travelTo('2026-12-07 07:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create();
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.edit')->create();
        $firstAid = TrainingCourse::factory()->create(['name' => 'First aid']);
        TrainingRecord::factory()->create(['user_id' => $tom->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2023-12-30', 'expires_on' => '2026-12-30']);
        TrainingRecord::factory()->create(['user_id' => $sam->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2023-12-20', 'expires_on' => '2026-12-20']);
        TrainingRecord::factory()->create(['user_id' => $sam->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2026-12-01', 'expires_on' => '2029-12-01']);
        CorrectiveAction::factory()->create(['title' => 'Fit a guard', 'owner_id' => $tom->id, 'due_on' => '2026-12-09']);
        CorrectiveAction::factory()->create(['owner_id' => $tom->id, 'due_on' => '2026-12-09', 'done_at' => now()]);
        $supplier = Supplier::factory()->create(['name' => 'Acme Filters']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'iso_9001', 'expires_on' => '2027-01-01']);

        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertEqualsCanonicalizing([
            'Your First aid certificate runs out 30 Dec 2026',
            'Fit a guard is due 9 Dec 2026',
        ], $tom->notifications->pluck('data.title')->all());
        $this->assertCount(0, $sam->notifications);
        $this->assertSame('Acme Filters’s ISO 9001 (quality) runs out 1 Jan 2027', $buyer->notifications->sole()->data['title']);
    }

    public function test_vehicles_fire_alarm_tests_and_ppe_are_reminded(): void
    {
        $this->travelTo('2026-12-07 07:00:00');
        $fleetManager = User::factory()->withPermissions('fleet.view', 'fleet.edit')->create();
        $driver = User::factory()->withPermissions('fleet.view')->create();
        $fireWarden = User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create();
        $storeman = User::factory()->withPermissions('ppe.view', 'ppe.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        Vehicle::factory()->create(['registration' => 'FV21ABC', 'user_id' => $driver->id, 'mot_due_on' => '2026-12-14', 'service_due_on' => '2026-12-01']);
        Vehicle::factory()->create(['registration' => 'FV19OLD', 'status' => 'off_road', 'mot_due_on' => '2026-12-08']);
        $callPoint = FireCallPoint::create(['code' => 'CP-01', 'location' => 'Reception']);
        FireAlarmTest::create(['fire_call_point_id' => $callPoint->id, 'tested_at' => '2026-11-27 10:00:00', 'passed' => true]);
        PpeIssue::create(['user_id' => $tom->id, 'kind' => 'hi_vis', 'quantity' => 1, 'issued_on' => '2026-06-01', 'replace_by' => '2026-12-20']);
        PpeIssue::create(['user_id' => $tom->id, 'kind' => 'hi_vis', 'quantity' => 1, 'issued_on' => '2026-06-01', 'replace_by' => '2026-12-10', 'returned_on' => '2026-12-01']);

        $this->artisan('reminders:send')->expectsOutput('Sent 7 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertEqualsCanonicalizing([
            'The MOT on FV21ABC is due 14 Dec 2026',
            'The service on FV21ABC is overdue',
        ], $fleetManager->notifications->pluck('data.title')->all());
        $this->assertCount(2, $driver->notifications);
        $this->assertSame('The weekly fire alarm test is overdue', $fireWarden->notifications->sole()->data['title']);
        $this->assertSame('Tom Achebe’s Hi-vis vest or jacket should be replaced 20 Dec 2026', $tom->notifications->sole()->data['title']);
        $this->assertCount(1, $storeman->notifications);

        $this->travelTo('2026-12-20 07:00:00');
        FireAlarmTest::create(['fire_call_point_id' => $callPoint->id, 'tested_at' => '2026-12-18 10:00:00', 'passed' => true]);
        $this->artisan('reminders:send');
        $this->assertSame('Tom Achebe’s Hi-vis vest or jacket should be replaced today', $tom->fresh()->unreadNotifications->sortByDesc('created_at')->first()->data['title']);
        $this->assertCount(1, $fireWarden->fresh()->notifications);
    }

    public function test_substance_reviews_waiting_post_and_extinguisher_services_are_reminded(): void
    {
        $this->travelTo('2026-12-07 07:00:00');
        $safetyLead = User::factory()->withPermissions('substances.view', 'substances.edit')->create();
        $owner = User::factory()->withPermissions('substances.view')->create();
        $fireWarden = User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create();
        $tom = User::factory()->create();

        Substance::factory()->create(['name' => 'Thick bleach', 'reviewed_on' => '2025-12-20', 'owner_id' => $owner->id, 'archived_at' => null]);
        Substance::factory()->create(['name' => 'Old degreaser', 'reviewed_on' => '2025-12-20', 'archived_at' => now()]);
        Substance::factory()->create(['name' => 'Fresh paint', 'reviewed_on' => '2026-11-01', 'archived_at' => null]);
        Parcel::create(['user_id' => $tom->id, 'size' => 'small', 'sender' => 'Screwfix', 'received_at' => '2026-12-03 09:00:00']);
        Parcel::create(['user_id' => $tom->id, 'size' => 'letter', 'received_at' => '2026-12-06 09:00:00']);
        Parcel::create(['user_id' => $tom->id, 'size' => 'large', 'received_at' => '2026-11-20 09:00:00', 'collected_at' => '2026-11-21 09:00:00']);
        FireExtinguisher::create(['code' => 'FE-01', 'type' => 'co2', 'location' => 'Server room', 'last_serviced_on' => '2025-12-07']);
        FireExtinguisher::create(['code' => 'FE-02', 'type' => 'foam', 'location' => 'Bay 1', 'last_serviced_on' => '2026-06-01']);

        $this->artisan('reminders:send')->expectsOutput('Sent 4 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertSame('The assessment for Thick bleach is due a review 20 Dec 2026', $safetyLead->notifications->sole()->data['title']);
        $this->assertCount(1, $owner->notifications);
        $this->assertSame('Your post is still waiting at reception', $tom->notifications->sole()->data['title']);
        $this->assertSame('Small parcel from Screwfix, in since 3 Dec.', $tom->notifications->sole()->data['detail']);
        $this->assertSame('Extinguisher FE-01 is due a service today', $fireWarden->notifications->sole()->data['title']);

        $this->travelTo('2026-12-20 07:00:00');
        $this->artisan('reminders:send');
        $this->assertSame('The assessment for Thick bleach is due a review today', $safetyLead->fresh()->notifications->sortByDesc('created_at')->first()->data['title']);
        $this->assertCount(2, $tom->fresh()->notifications);
    }
}
