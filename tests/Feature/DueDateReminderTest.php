<?php

namespace Tests\Feature;

use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\AsbestosItem;
use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\BackupJob;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\CctvRequest;
use App\Models\ChangeRequest;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\CompanyCard;
use App\Models\CompanyEvent;
use App\Models\Complaint;
use App\Models\ContinuityPlan;
use App\Models\Contract;
use App\Models\ContractorVisit;
use App\Models\CorrectiveAction;
use App\Models\CourierBooking;
use App\Models\CustomerReturn;
use App\Models\DataBreach;
use App\Models\DataRequest;
use App\Models\Defibrillator;
use App\Models\DeliveryDiscrepancy;
use App\Models\DockBooking;
use App\Models\DseAssessment;
use App\Models\EmergencyLight;
use App\Models\Equipment;
use App\Models\EquipmentCalibration;
use App\Models\EvacuationPlan;
use App\Models\FgasUnit;
use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\Fridge;
use App\Models\Gift;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\InsurancePolicy;
use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\Invoice;
use App\Models\ItRenewal;
use App\Models\Ladder;
use App\Models\LeaverChecklist;
use App\Models\LeaveRequest;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\LoadingDock;
use App\Models\LockupCheck;
use App\Models\LoneWorkSession;
use App\Models\MaintenanceTask;
use App\Models\Meeting;
use App\Models\OnCallWeek;
use App\Models\PackagingMovement;
use App\Models\PackagingType;
use App\Models\Parcel;
use App\Models\PatAppliance;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Models\PpeIssue;
use App\Models\PressureSystem;
use App\Models\Probation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\RackingRun;
use App\Models\RetentionRule;
use App\Models\RightToWorkCheck;
use App\Models\Risk;
use App\Models\SafetyRole;
use App\Models\SafetyStation;
use App\Models\ServiceOutage;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\SiteInduction;
use App\Models\SiteKey;
use App\Models\SoftwareSubscription;
use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\Substance;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\SupplierReturn;
use App\Models\SupplyRequest;
use App\Models\Tag;
use App\Models\Timesheet;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
use App\Models\Warehouse;
use App\Models\WaterCheck;
use App\Models\WaterOutlet;
use App\Models\WhistleblowingReport;
use App\Models\WorkOrder;
use App\Models\YardTrailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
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

    public function test_cleaning_water_inductions_and_calibration_are_reminded(): void
    {
        $this->travelTo('2026-12-09 07:00:00');
        $facilities = User::factory()->withPermissions('cleaning.view', 'cleaning.edit', 'water.view', 'water.log')->create();
        $safetyLead = User::factory()->withPermissions('inductions.view', 'inductions.edit')->create();
        $engineer = User::factory()->withPermissions('equipment.view', 'equipment.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $canteen = CleaningArea::create(['name' => 'Canteen', 'frequency' => 'daily']);
        CleaningLog::create(['cleaning_area_id' => $canteen->id, 'cleaned_at' => '2026-12-06 08:00:00']);
        CleaningArea::create(['name' => 'Never cleaned', 'frequency' => 'weekly']);
        $reception = CleaningArea::create(['name' => 'Reception', 'frequency' => 'weekly']);
        CleaningLog::create(['cleaning_area_id' => $reception->id, 'cleaned_at' => '2026-12-05 08:00:00']);

        $shower = WaterOutlet::create(['name' => 'Gym shower', 'supply' => 'hot', 'little_used' => true]);
        WaterCheck::create(['water_outlet_id' => $shower->id, 'kind' => 'flush', 'checked_at' => '2026-11-30 08:00:00']);
        WaterCheck::create(['water_outlet_id' => $shower->id, 'kind' => 'temperature', 'temperature' => 55, 'checked_at' => '2026-12-01 08:00:00']);

        SiteInduction::create(['user_id' => $tom->id, 'inducted_on' => '2025-12-16', 'expires_on' => '2026-12-16']);
        SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Sparks', 'inducted_on' => '2026-03-01', 'expires_on' => '2027-03-01']);

        $wrench = Equipment::factory()->create(['asset_tag' => 'TW-01', 'name' => 'Torque wrench', 'status' => 'in_use', 'calibration_every_months' => 12]);
        EquipmentCalibration::create(['equipment_id' => $wrench->id, 'calibrated_on' => '2026-01-08', 'next_due_on' => '2027-01-08', 'passed' => true, 'calibrated_by' => 'Midland Calibration']);

        // Canteen overdue clean, the shower's flush, Tom's induction (to Tom and the lead), the wrench.
        $this->artisan('reminders:send')->expectsOutput('Sent 5 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertEqualsCanonicalizing(['Canteen is overdue a clean', 'Gym shower is overdue a flush'], $facilities->notifications->pluck('data.title')->all());
        $this->assertSame('Tom Achebe’s site induction runs out on 16 Dec 2026', $tom->notifications->sole()->data['title']);
        $this->assertCount(1, $safetyLead->notifications);
        $this->assertSame('TW-01 Torque wrench is due calibrating 8 Jan 2027', $engineer->notifications->sole()->data['title']);
        $this->assertSame('Last calibrated by Midland Calibration.', $engineer->notifications->sole()->data['detail']);
    }

    public function test_lone_working_on_call_supplies_and_pest_visits_are_reminded(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        $monitor = User::factory()->withPermissions('lone_working.view', 'lone_working.monitor')->create();
        $helena = User::factory()->withPermissions('lone_working.view', 'lone_working.monitor')->create(['name' => 'Helena Brandt']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $stores = User::factory()->withPermissions('supplies.view', 'supplies.edit')->create();
        $facilities = User::factory()->withPermissions('pests.view', 'pests.edit')->create();

        $session = LoneWorkSession::create([
            'user_id' => $helena->id, 'location' => 'Plant room', 'activity' => 'Boiler service', 'phone' => '07700 900123', 'check_every_minutes' => 30,
            'started_at' => '2026-12-11 06:00:00', 'expected_end_at' => '2026-12-11 10:00:00', 'last_check_in_at' => '2026-12-11 06:00:00',
        ]);
        OnCallWeek::create(['week_starting' => '2026-12-14', 'user_id' => $tom->id]);
        OnCallWeek::create(['week_starting' => '2026-12-21', 'user_id' => $tom->id]);
        $paper = SupplyRequest::create(['user_id' => $tom->id, 'item' => 'A4 paper', 'quantity' => 5]);
        $paper->forceFill(['created_at' => '2026-12-08 09:00:00'])->save();
        SupplyRequest::create(['user_id' => $tom->id, 'item' => 'Biros', 'quantity' => 10]);
        PestVisit::create(['visited_on' => '2026-11-20', 'contractor' => 'Northgate', 'next_visit_on' => '2026-12-18']);
        PestSighting::create(['location' => 'Bin store', 'pest' => 'rodents']);

        // Tom's week, the paper and the visit; the missed check-in is left to the frequent run.
        $this->artisan('reminders:send')->expectsOutput('Sent 3 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
        $this->assertSame(0, $monitor->notifications()->count());

        // The missed check-in goes to the other monitor, not Helena.
        $this->artisan('reminders:send --lone-working')->expectsOutput('Sent 1 reminder.');

        $this->assertSame('Helena Brandt has missed a check-in', $monitor->notifications->sole()->data['title']);
        $this->assertSame('Working alone at Plant room, due 06:30. Call 07700 900123.', $monitor->notifications->sole()->data['detail']);
        $this->assertCount(0, $helena->notifications);
        $this->assertSame('You’re on call next week, 14 Dec to 20 Dec', $tom->notifications->sole()->data['title']);
        $this->assertSame('1 supplies request waiting more than 2 days', $stores->notifications->sole()->data['title']);
        $this->assertSame('Pest control visit on 18 Dec', $facilities->notifications->sole()->data['title']);
        $this->assertSame('1 open sighting to show the contractor.', $facilities->notifications->sole()->data['detail']);

        // Checking in clears it; missing the next one tells the monitors again, from the frequent run.
        $session->update(['last_check_in_at' => '2026-12-11 07:00:00']);
        $this->artisan('reminders:send --lone-working')->expectsOutput('Sent 0 reminders.');
        $this->travelTo('2026-12-11 07:35:00');
        $this->artisan('reminders:send --lone-working')->expectsOutput('Sent 1 reminder.');
        $this->assertCount(2, $monitor->fresh()->notifications);
    }

    public function test_a_failing_reminder_group_is_reported_and_the_rest_still_go_out(): void
    {
        $this->travelTo('2026-12-04 07:00:00');
        Exceptions::fake();
        $owner = User::factory()->create();
        $holder = User::factory()->create();
        Contract::factory()->create(['owner_id' => $owner->id, 'ends_on' => '2027-01-10', 'notice_days' => 30]);
        Equipment::factory()->create(['assigned_to_id' => $holder->id, 'warranty_ends_on' => '2026-12-15']);
        Contract::retrieved(fn () => throw new RuntimeException('Contracts are unreachable'));

        $this->artisan('reminders:send')->expectsOutput('remindContractOwners failed: Contracts are unreachable')->assertFailed();

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Contracts are unreachable');
        $this->assertCount(0, $owner->notifications);
        $this->assertCount(1, $holder->notifications);
    }

    public function test_a_reminder_that_fails_to_send_is_tried_again_on_the_next_run(): void
    {
        $this->travelTo('2026-12-04 07:00:00');
        Exceptions::fake();
        $owner = User::factory()->create();
        Contract::factory()->create(['owner_id' => $owner->id, 'ends_on' => '2027-01-10', 'notice_days' => 30]);
        $failing = true;
        Event::listen(NotificationSending::class, function () use (&$failing): void {
            if ($failing) {
                throw new RuntimeException('Mail server down');
            }
        });

        $this->artisan('reminders:send')->assertFailed();
        $this->assertCount(0, $owner->notifications);

        $failing = false;
        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.')->assertSuccessful();
        $this->assertCount(1, $owner->fresh()->notifications);
    }

    public function test_a_reminder_another_run_has_claimed_is_not_sent_again(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        $monitor = User::factory()->withPermissions('lone_working.view', 'lone_working.monitor')->create();
        $worker = User::factory()->create();
        LoneWorkSession::create([
            'user_id' => $worker->id, 'location' => 'Plant room', 'activity' => 'Boiler service', 'phone' => '07700 900123', 'check_every_minutes' => 30,
            'started_at' => '2026-12-11 06:00:00', 'expected_end_at' => '2026-12-11 10:00:00', 'last_check_in_at' => '2026-12-11 06:00:00',
        ]);
        // The other run claims the key just before this one sends.
        $otherRunStarted = false;
        Event::listen(NotificationSending::class, function () use (&$otherRunStarted): void {
            if (! $otherRunStarted) {
                $otherRunStarted = true;
                $this->artisan('reminders:send --lone-working');
            }
        });

        $this->artisan('reminders:send --lone-working');

        $this->assertCount(1, $monitor->notifications);
    }

    public function test_the_everyone_tag_is_looked_up_once_however_many_people_there_are(): void
    {
        $this->travelTo('2026-12-04 07:00:00');
        User::factory()->count(5)->withPermissions('equipment.view', 'equipment.edit')->create();
        Equipment::factory()->create(['warranty_ends_on' => '2026-12-15']);
        DB::connection(config('fortvale.connections.people'))->enableQueryLog();

        $this->artisan('reminders:send')->assertSuccessful();

        $everyoneLookups = collect(DB::connection(config('fortvale.connections.people'))->getQueryLog())
            ->filter(fn (array $query): bool => str_contains($query['query'], 'is_everyone'));
        $this->assertCount(1, $everyoneLookups);
    }

    public function test_meeting_actions_pat_retests_dse_and_tomorrows_docks_are_reminded(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $tester = User::factory()->withPermissions('pat.view', 'pat.test')->create();
        $goodsIn = User::factory()->withPermissions('docks.view', 'docks.edit')->create();

        $meeting = Meeting::create(['title' => 'Site safety', 'held_on' => '2026-12-01', 'user_id' => $priya->id]);
        $meeting->actions()->create(['description' => 'Order new signs', 'owner_id' => $priya->id, 'due_on' => '2026-12-13']);
        $meeting->actions()->create(['description' => 'Fix the gate', 'owner_id' => $tom->id, 'due_on' => '2026-12-10']);
        $meeting->actions()->create(['description' => 'Old one', 'owner_id' => $tom->id, 'due_on' => '2026-11-20']);
        $meeting->actions()->create(['description' => 'Done', 'owner_id' => $tom->id, 'due_on' => '2026-12-11', 'done_at' => now()]);

        $kettle = PatAppliance::create(['asset_code' => 'PAT-0002', 'description' => 'Kettle', 'retest_months' => 12]);
        $kettle->tests()->create(['tested_on' => '2025-12-01', 'passed' => true, 'tested_by' => 'Sparks Ltd']);
        PatAppliance::create(['asset_code' => 'PAT-0001', 'description' => 'Never tested', 'retest_months' => 12]);
        $fine = PatAppliance::create(['asset_code' => 'PAT-0003', 'description' => 'Fan', 'retest_months' => 12]);
        $fine->tests()->create(['tested_on' => '2026-06-01', 'passed' => true, 'tested_by' => 'Sparks Ltd']);

        DseAssessment::create(['user_id' => $priya->id, 'completed_on' => '2025-12-20', 'issues' => [], 'issue_count' => 0]);
        DseAssessment::create(['user_id' => $tom->id, 'completed_on' => '2025-12-11', 'issues' => [], 'issue_count' => 0]);
        DseAssessment::create(['user_id' => $tom->id, 'completed_on' => '2026-06-01', 'issues' => [], 'issue_count' => 0]);

        $dock = LoadingDock::create(['name' => 'Dock 2']);
        DockBooking::create(['loading_dock_id' => $dock->id, 'kind' => 'delivery', 'haulier' => 'Bracken Timber', 'starts_at' => '2026-12-12 10:30', 'ends_at' => '2026-12-12 11:00', 'user_id' => $priya->id]);
        DockBooking::create(['loading_dock_id' => $dock->id, 'kind' => 'collection', 'haulier' => 'Northline', 'starts_at' => '2026-12-12 08:00', 'ends_at' => '2026-12-12 09:00', 'user_id' => $priya->id]);

        // Priya's signs and her DSE, Tom's overdue gate (not the old or done ones), the PAT list and the docks.
        $this->artisan('reminders:send')->expectsOutput('Sent 5 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertEqualsCanonicalizing(['Due 13 Dec: Order new signs', 'Your DSE assessment is due 20 Dec'], $priya->notifications->pluck('data.title')->all());
        $this->assertSame(['Overdue since 10 Dec: Fix the gate'], $tom->notifications->pluck('data.title')->all());
        $this->assertSame('/meetings/'.$meeting->id, $tom->notifications->sole()->data['url']);
        $this->assertSame('2 appliances due a PAT retest', $tester->notifications->sole()->data['title']);
        $this->assertSame('2 overdue. First: PAT-0002, PAT-0001.', $tester->notifications->sole()->data['detail']);
        $this->assertSame('2 dock bookings tomorrow', $goodsIn->notifications->sole()->data['title']);
        $this->assertSame('First: Northline, Dock 2 at 08:00.', $goodsIn->notifications->sole()->data['detail']);
    }

    public function test_open_risks_due_for_review_are_reminded_to_their_owner_or_to_risk_editors(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $owner = User::factory()->withPermissions('risks.view', 'risks.edit')->create();
        $viewer = User::factory()->withPermissions('risks.view')->create();
        $editor = User::factory()->withPermissions('risks.view', 'risks.edit')->create();

        $racking = Risk::factory()->create(['title' => 'Racking collapse', 'owner_id' => $owner->id, 'likelihood' => 3, 'impact' => 4, 'review_on' => '2026-12-18']);
        Risk::factory()->create(['title' => 'Lone working', 'owner_id' => $owner->id, 'review_on' => '2026-12-10']);
        Risk::factory()->create(['title' => 'Cyber attack', 'owner_id' => $viewer->id, 'review_on' => '2026-12-11']);
        Risk::factory()->create(['title' => 'Nobody owns it', 'review_on' => '2026-12-11']);
        Risk::factory()->create(['title' => 'Far off', 'owner_id' => $owner->id, 'review_on' => '2026-12-25']);
        Risk::factory()->create(['title' => 'Long overdue', 'owner_id' => $owner->id, 'review_on' => '2026-11-20']);
        Risk::factory()->create(['title' => 'Closed', 'owner_id' => $owner->id, 'review_on' => '2026-12-11', 'status' => 'closed']);

        // The owner's two, and the viewer's and the unowned one to both risk editors.
        $this->artisan('reminders:send')->expectsOutput('Sent 6 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertEqualsCanonicalizing(
            ['Risk review due 18 Dec: Racking collapse', 'Risk review overdue since 10 Dec: Lone working', 'Risk review due today: Cyber attack', 'Risk review due today: Nobody owns it'],
            $owner->notifications->pluck('data.title')->all(),
        );
        $this->assertEqualsCanonicalizing(['Risk review due today: Cyber attack', 'Risk review due today: Nobody owns it'], $editor->notifications->pluck('data.title')->all());
        $this->assertCount(0, $viewer->notifications);
        $reminder = $owner->notifications->firstWhere('data.title', 'Risk review due 18 Dec: Racking collapse');
        $this->assertSame('High risk, scored 12 · review it to score it again and set the next date.', $reminder->data['detail']);
        $this->assertSame('/risks/'.$racking->id, $reminder->data['url']);

        $racking->review($owner, 3, 3, 'Beams replaced', '2027-06-18');
        $this->travelTo('2026-12-18 07:00:00');
        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.');
        $this->assertSame(['Risk review due 25 Dec: Far off'], $owner->fresh()->unreadNotifications()->whereDate('created_at', '2026-12-18')->get()->pluck('data.title')->all());
    }

    public function test_maintenance_tasks_coming_due_are_reminded_to_their_assignee_or_to_planners(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $assignee = User::factory()->withPermissions('maintenance.view')->create();
        $planner = User::factory()->withPermissions('maintenance.view', 'maintenance.edit')->create();
        $cannotSee = User::factory()->create();

        $boiler = MaintenanceTask::factory()->create(['name' => 'Service the boiler', 'asset' => 'Boiler room', 'every_days' => 30, 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-14']);
        MaintenanceTask::factory()->create(['name' => 'Clear the gutters', 'every_days' => 91, 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-10']);
        MaintenanceTask::factory()->create(['name' => 'Test the fire alarm', 'every_days' => 7, 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-11']);
        MaintenanceTask::factory()->create(['name' => 'Walk the yard', 'every_days' => 1, 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-11']);
        MaintenanceTask::factory()->create(['name' => 'Check the gate', 'every_days' => 1, 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-10']);
        MaintenanceTask::factory()->create(['name' => 'Nobody assigned', 'next_due_on' => '2026-12-11']);
        MaintenanceTask::factory()->create(['name' => 'Assignee cannot see it', 'assignee_id' => $cannotSee->id, 'next_due_on' => '2026-12-11']);
        MaintenanceTask::factory()->create(['name' => 'Far off', 'assignee_id' => $assignee->id, 'next_due_on' => '2026-12-20']);
        MaintenanceTask::factory()->create(['name' => 'Long overdue', 'assignee_id' => $assignee->id, 'next_due_on' => '2026-11-20']);

        // The assignee's four (not the daily one due today), and two to the planner.
        $this->artisan('reminders:send')->expectsOutput('Sent 6 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertEqualsCanonicalizing(
            ['Maintenance due 14 Dec: Service the boiler', 'Maintenance overdue since 10 Dec: Clear the gutters', 'Maintenance due today: Test the fire alarm', 'Maintenance overdue since 10 Dec: Check the gate'],
            $assignee->notifications->pluck('data.title')->all(),
        );
        $this->assertEqualsCanonicalizing(['Maintenance due today: Nobody assigned', 'Maintenance due today: Assignee cannot see it'], $planner->notifications->pluck('data.title')->all());
        $this->assertCount(0, $cannotSee->notifications);
        $reminder = $assignee->notifications->firstWhere('data.title', 'Maintenance due 14 Dec: Service the boiler');
        $this->assertSame('Boiler room · Monthly · mark it done to set the next date.', $reminder->data['detail']);
        $this->assertSame('/maintenance/'.$boiler->id, $reminder->data['url']);

        $this->travelTo('2026-12-14 07:00:00');
        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.');
        $this->assertSame(['Maintenance due today: Service the boiler'], $assignee->fresh()->notifications()->whereDate('created_at', '2026-12-14')->get()->pluck('data.title')->all());
    }

    public function test_unpaid_supplier_invoices_coming_due_are_reminded_to_finance(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $approver = User::factory()->withPermissions('invoices.view', 'invoices.approve')->create();
        $logger = User::factory()->withPermissions('invoices.view', 'invoices.create', 'invoices.approve')->create();
        $payer = User::factory()->withPermissions('invoices.view', 'invoices.edit')->create();
        $supplier = Supplier::factory()->create(['name' => 'Northline']);
        $invoice = fn (string $number, string $status, string $dueOn): Invoice => Invoice::factory()->create(['supplier_id' => $supplier->id, 'number' => $number, 'status' => $status, 'due_on' => $dueOn, 'amount_cents' => 125000, 'logged_by_id' => $logger->id]);

        $toApprove = $invoice('INV-1', 'received', '2026-12-14');
        $invoice('INV-2', 'approved', '2026-12-11');
        $invoice('INV-3', 'approved', '2026-12-10');
        $invoice('INV-4', 'disputed', '2026-12-11');
        $invoice('INV-5', 'paid', '2026-12-11');
        $invoice('INV-6', 'received', '2026-12-20');
        $invoice('INV-7', 'approved', '2026-11-20');

        // INV-1 to the approver but not to who logged it; INV-2 and INV-3 to the payer.
        $this->artisan('reminders:send')->expectsOutput('Sent 3 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $this->assertSame(['Due 14 Dec: invoice INV-1 from Northline'], $approver->notifications->pluck('data.title')->all());
        $this->assertCount(0, $logger->notifications);
        $this->assertEqualsCanonicalizing(
            ['Due today: invoice INV-2 from Northline', 'Overdue since 10 Dec: invoice INV-3 from Northline'],
            $payer->notifications->pluck('data.title')->all(),
        );
        $reminder = $approver->notifications->sole();
        $this->assertSame(PurchaseOrder::money(125000).' · approve it so it can be paid.', $reminder->data['detail']);
        $this->assertSame('/invoices/'.$toApprove->id, $reminder->data['url']);
    }

    public function test_work_orders_still_open_after_their_due_date_are_chased_once(): void
    {
        $this->travelTo('2026-12-11 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $assignee = User::factory()->withPermissions('work_orders.view')->create();
        $planner = User::factory()->withPermissions('work_orders.view', 'work_orders.edit')->create();
        $cannotSee = User::factory()->create();

        $gate = WorkOrder::factory()->create(['title' => 'Fix the gate', 'priority' => 'high', 'status' => 'in_progress', 'assignee_id' => $assignee->id, 'due_on' => '2026-12-10']);
        WorkOrder::factory()->create(['title' => 'Nobody assigned', 'due_on' => '2026-12-10']);
        WorkOrder::factory()->create(['title' => 'Assignee cannot see it', 'assignee_id' => $cannotSee->id, 'due_on' => '2026-12-10']);
        WorkOrder::factory()->create(['title' => 'Already done', 'status' => 'done', 'assignee_id' => $assignee->id, 'due_on' => '2026-12-10']);
        WorkOrder::factory()->create(['title' => 'Cancelled', 'status' => 'cancelled', 'assignee_id' => $assignee->id, 'due_on' => '2026-12-10']);
        WorkOrder::factory()->create(['title' => 'Due today', 'assignee_id' => $assignee->id, 'due_on' => '2026-12-11']);
        WorkOrder::factory()->create(['title' => 'Long overdue', 'assignee_id' => $assignee->id, 'due_on' => '2026-11-20']);
        WorkOrder::factory()->create(['title' => 'No due date', 'assignee_id' => $assignee->id]);

        $this->artisan('reminders:send')->expectsOutput('Sent 3 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');

        $reminder = $assignee->notifications->sole();
        $this->assertSame('Work order overdue since 10 Dec: Fix the gate', $reminder->data['title']);
        $this->assertSame('High priority, in progress · finish it or set a new due date.', $reminder->data['detail']);
        $this->assertSame('/work-orders/'.$gate->id, $reminder->data['url']);
        $this->assertEqualsCanonicalizing(
            ['Work order overdue since 10 Dec: Nobody assigned', 'Work order overdue since 10 Dec: Assignee cannot see it'],
            $planner->notifications->pluck('data.title')->all(),
        );
        $this->assertCount(0, $cannotSee->notifications);

        // Next day, only the one due on the 11th is chased; the others are not chased again.
        $this->travelTo('2026-12-12 07:00:00');
        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.');
        $this->assertSame(['Work order overdue since 11 Dec: Due today'], $assignee->fresh()->notifications()->whereDate('created_at', '2026-12-12')->get()->pluck('data.title')->all());
    }

    public function test_return_to_work_asbestos_lifting_fridges_and_out_of_hours_are_reminded(): void
    {
        $this->travelTo('2026-12-09 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create();
        $surveyor = User::factory()->withPermissions('asbestos.view', 'asbestos.edit')->create();
        $engineer = User::factory()->withPermissions('lifting.view', 'lifting.edit')->create();
        $kitchen = User::factory()->withPermissions('fridges.view', 'fridges.log')->create();
        $security = User::factory()->withPermissions('after_hours.view', 'after_hours.approve')->create();
        $derek = User::factory()->create(['name' => 'Derek Lamar']);

        LeaveRequest::create(['user_id' => $derek->id, 'type' => 'sick', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-04', 'days' => 4, 'status' => 'approved']);
        LeaveRequest::create(['user_id' => $derek->id, 'type' => 'annual', 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-21', 'days' => 2, 'status' => 'approved']);

        $board = AsbestosItem::create(['reference' => 'ACM-02', 'material' => 'Board', 'location' => 'Plant room', 'reinspect_months' => 12, 'condition' => 'good']);
        $board->inspections()->create(['inspected_on' => '2025-12-15', 'condition' => 'good', 'inspected_by' => 'Surveyor']);
        $tiles = AsbestosItem::create(['reference' => 'ACM-01', 'material' => 'Tiles', 'location' => 'Canteen', 'reinspect_months' => 12, 'condition' => 'good']);
        $tiles->inspections()->create(['inspected_on' => '2026-11-01', 'condition' => 'good', 'inspected_by' => 'Surveyor']);

        LiftingEquipment::create(['reference' => 'LE-09', 'name' => 'New sling', 'kind' => 'accessory', 'swl_kg' => 1000, 'exam_months' => 6]);
        $forklift = LiftingEquipment::create(['reference' => 'LE-01', 'name' => 'Forklift', 'kind' => 'forklift', 'swl_kg' => 2500, 'exam_months' => 12]);
        $forklift->examinations()->create(['examined_on' => '2026-10-01', 'examiner' => 'Allied', 'result' => 'pass']);

        $fridge = Fridge::create(['name' => 'Canteen fridge', 'kind' => 'fridge', 'min_c' => 0, 'max_c' => 5]);
        $fridge->readings()->create(['taken_at' => '2026-12-08 09:00', 'temperature_c' => 3, 'in_range' => true]);
        $read = Fridge::create(['name' => 'Vaccine fridge', 'kind' => 'medical', 'min_c' => 2, 'max_c' => 8]);

        AfterHoursRequest::create(['user_id' => $derek->id, 'starts_at' => '2026-12-09 20:00', 'ends_at' => '2026-12-09 23:00', 'reason' => 'Stock count', 'status' => 'pending']);
        AfterHoursRequest::create(['user_id' => $derek->id, 'starts_at' => '2026-12-12 09:00', 'ends_at' => '2026-12-12 12:00', 'reason' => 'Saturday', 'status' => 'pending']);

        // Return to work, ACM-02 (due 15 Dec), LE-09 (never examined) and tonight's request; fridges wait for their own run.
        $this->artisan('reminders:send')->expectsOutput('Sent 4 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
        $this->assertSame(['1 return-to-work interview to hold', 'Back from sick leave: Derek Lamar.'], [$manager->notifications->sole()->data['title'], $manager->notifications->sole()->data['detail']]);
        $this->assertSame(['1 asbestos item to inspect', 'First: ACM-02.'], [$surveyor->notifications->sole()->data['title'], $surveyor->notifications->sole()->data['detail']]);
        $this->assertSame(['1 lifting item to examine or repair', '1 not to be used. First: LE-09.'], [$engineer->notifications->sole()->data['title'], $engineer->notifications->sole()->data['detail']]);
        $this->assertSame(['1 out-of-hours request for tonight waiting', 'Derek Lamar from 20:00.'], [$security->notifications->sole()->data['title'], $security->notifications->sole()->data['detail']]);
        $this->assertCount(0, $kitchen->notifications);

        $this->travelTo('2026-12-09 11:00:00');
        $read->readings()->create(['taken_at' => now()->subHour(), 'temperature_c' => 5, 'in_range' => true]);
        $this->artisan('reminders:send --fridges')->expectsOutput('Sent 1 reminder.');
        $this->artisan('reminders:send --fridges')->expectsOutput('Sent 0 reminders.');
        $this->assertSame(['1 fridge not read today', 'Canteen fridge.'], [$kitchen->fresh()->notifications->sole()->data['title'], $kitchen->fresh()->notifications->sole()->data['detail']]);
    }

    public function test_a_reminder_listing_many_records_keeps_its_key_within_the_column(): void
    {
        $this->travelTo('2026-12-09 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create();
        $staff = User::factory()->count(40)->create();
        foreach ($staff as $person) {
            LeaveRequest::create(['user_id' => $person->id, 'type' => 'sick', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-04', 'days' => 4, 'status' => 'approved']);
        }

        $this->artisan('reminders:send')->expectsOutput('Sent 1 reminder.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
        $key = DB::connection(config('fortvale.connections.people'))->table('sent_reminders')->sole()->reminder_key;
        $this->assertStringStartsWith('return-to-work:', $key);
        $this->assertLessThanOrEqual(120, strlen($key));
        $this->assertSame('40 return-to-work interviews to hold', $manager->notifications->sole()->data['title']);
    }

    public function test_safety_registers_and_leavers_are_reminded(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $fireMarshal = User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create();
        $facilities = User::factory()->withPermissions('ladders.view', 'ladders.edit', 'safety_stations.view', 'safety_stations.check')->create();
        $firstAider = User::factory()->withPermissions('defibrillators.view', 'defibrillators.edit')->create();
        $hr = User::factory()->withPermissions('onboarding.view', 'onboarding.edit')->create();

        $light = EmergencyLight::create(['reference' => 'EL-02', 'kind' => 'maintained', 'location' => 'Stair 1']);
        $light->tests()->create(['tested_on' => '2026-12-01', 'kind' => 'monthly', 'result' => 'fail', 'notes' => 'Dead']);
        $door = FireDoor::create(['reference' => 'FD-01', 'location' => 'Stair 1', 'rating' => 'FD30', 'inspect_months' => 6]);
        $door->inspections()->create(['inspected_on' => '2026-11-01', 'passed' => true]);
        $ladder = Ladder::create(['reference' => 'LAD-02', 'kind' => 'extension', 'inspect_months' => 3]);
        $ladder->inspections()->create(['inspected_on' => '2026-12-01', 'passed' => false, 'faults' => ['feet']]);
        Ladder::create(['reference' => 'LAD-05', 'kind' => 'kick_stool', 'inspect_months' => 6]);
        $aed = Defibrillator::create(['reference' => 'AED-01', 'location' => 'Reception', 'pads_expire_on' => '2026-12-01']);
        $aed->checks()->create(['checked_on' => '2026-12-09', 'passed' => true]);
        $kit = SafetyStation::create(['reference' => 'SK-01', 'kind' => 'spill_oil', 'location' => 'Goods in']);
        $kit->checks()->create(['checked_on' => '2026-12-01', 'passed' => true]);

        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $leaving = LeaverChecklist::create(['user_id' => $tom->id, 'leaves_on' => '2026-12-13']);
        $leaving->items()->create(['title' => 'Exit interview', 'position' => 0]);
        SiteKey::factory()->create(['code' => 'K-101', 'opens' => 'Plant room'])->issueTo($tom, $hr, null, null);
        $done = LeaverChecklist::create(['user_id' => User::factory()->create()->id, 'leaves_on' => '2026-12-10']);
        $done->items()->create(['title' => 'Exit interview', 'position' => 0, 'done_at' => now()]);

        // EL-02 failed; FD-01 is in date; LAD-02 failed and LAD-05 never inspected; AED-01's pads expired; SK-01 is in date; Tom leaves in 3 days.
        $this->artisan('reminders:send')->expectsOutput('Sent 4 reminders.')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
        $this->assertSame(['1 emergency light to test or repair', '1 failed. First: EL-02.'], [$fireMarshal->notifications->sole()->data['title'], $fireMarshal->notifications->sole()->data['detail']]);
        $this->assertSame(['2 ladders to inspect or repair', '1 failed and not to be used. First: LAD-02, LAD-05.'], [$facilities->notifications->sole()->data['title'], $facilities->notifications->sole()->data['detail']]);
        $this->assertSame(['1 defibrillator to check', '1 not ready. First: AED-01.'], [$firstAider->notifications->sole()->data['title'], $firstAider->notifications->sole()->data['detail']]);
        $this->assertSame(['Tom Achebe leaves on Sun 13 Dec', '1 task left. Still to hand back: K-101 Plant room.'], [$hr->notifications->sole()->data['title'], $hr->notifications->sole()->data['detail']]);

        $this->travelTo('2026-12-13 07:00:00');
        $this->artisan('reminders:send');
        $this->assertSame('Tom Achebe’s last day is today', $hr->fresh()->notifications()->latest('id')->first()->data['title']);
    }

    public function test_reminders_are_sent_on_the_furthest_milestone_day(): void
    {
        $this->travelTo('2026-12-07 07:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.edit')->create();
        $course = TrainingCourse::factory()->create(['name' => 'First aid']);
        TrainingRecord::factory()->create(['user_id' => $tom->id, 'training_course_id' => $course->id, 'completed_on' => '2024-01-06', 'expires_on' => '2027-01-06']);
        CorrectiveAction::factory()->create(['title' => 'Fit a guard', 'owner_id' => $tom->id, 'due_on' => '2026-12-10']);
        SupplierCertificate::create(['supplier_id' => Supplier::factory()->create(['name' => 'Acme Filters'])->id, 'type' => 'iso_9001', 'expires_on' => '2027-01-06']);
        PpeIssue::create(['user_id' => $tom->id, 'kind' => 'hi_vis', 'quantity' => 1, 'issued_on' => '2026-06-01', 'replace_by' => '2026-12-21']);
        $meeting = Meeting::create(['title' => 'Site safety', 'held_on' => '2026-12-01', 'user_id' => $tom->id]);
        $meeting->actions()->create(['description' => 'Order new signs', 'owner_id' => $tom->id, 'due_on' => '2026-12-10']);

        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertEqualsCanonicalizing([
            'Your First aid certificate runs out 6 Jan 2027',
            'Fit a guard is due 10 Dec 2026',
            'Tom Achebe’s Hi-vis vest or jacket should be replaced 21 Dec 2026',
            'Due 10 Dec: Order new signs',
        ], $tom->notifications->pluck('data.title')->all());
        $this->assertSame('Acme Filters’s ISO 9001 (quality) runs out 6 Jan 2027', $buyer->notifications->sole()->data['title']);
    }

    public function test_the_newer_safety_registers_remind_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $building = Building::factory()->create(['name' => 'Building C']);
        $fireSafety = User::factory()->withPermissions('fire_safety.edit', 'peeps.edit')->create();
        $facilities = User::factory()->withPermissions('building_certificates.edit', 'lev.edit', 'safety_roles.edit')->create();
        $warehouse = User::factory()->withPermissions('racking.edit', 'forklifts.edit')->create();

        $assessment = FireRiskAssessment::create(['building_id' => $building->id, 'assessed_on' => '2025-06-01', 'assessor' => 'J. Reid', 'risk_level' => 'moderate', 'review_months' => 12]);
        $assessment->actions()->create(['description' => 'Replace the stair 2 door closer', 'priority' => 'high', 'due_on' => '2025-06-08']);
        BuildingCertificate::create(['building_id' => $building->id, 'kind' => 'gas_safety', 'issued_on' => '2025-11-01', 'expires_on' => '2026-11-01', 'satisfactory' => true]);
        $run = RackingRun::create(['reference' => 'AISLE 4']);
        $run->inspections()->create(['inspected_on' => '2026-12-01', 'kind' => 'expert', 'inspector' => 'R. Patel']);
        $run->damages()->create(['found_on' => '2026-12-09', 'position' => 'Bay 5', 'severity' => 'red', 'description' => 'Beam dropped']);
        $truck = Forklift::create(['reference' => 'FLT 2', 'kind' => 'counterbalance']);
        $truck->checks()->create(['checked_on' => '2026-12-09', 'passed' => false, 'faults' => ['brakes'], 'notes' => 'Soft brakes']);
        $driver = User::factory()->create(['name' => 'Derek Lamar']);
        ForkliftOperator::create(['user_id' => $driver->id, 'kinds' => ['counterbalance'], 'trained_on' => '2023-11-01', 'expires_on' => '2026-11-20']);
        $hood = LevSystem::create(['reference' => 'LEV 2', 'name' => 'Dust extractor', 'controls' => 'Wood dust', 'exam_months' => 14]);
        $hood->examinations()->create(['examined_on' => '2026-12-01', 'examiner' => 'AirSafe', 'passed' => false, 'findings' => 'Split duct']);
        EvacuationPlan::create(['user_id' => User::factory()->create(['name' => 'Sam Okafor'])->id, 'needs' => ['mobility'], 'route' => 'Ground floor door', 'temporary_until' => '2026-12-01', 'reviewed_on' => '2026-11-01']);
        $role = SafetyRole::create(['name' => 'Fire marshal']);
        $role->targets()->create(['building_id' => $building->id, 'needed' => 1]);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing([
            '1 fire risk assessment to review or act on — 1 with overdue actions. First: Building C.',
            '1 evacuation plan to review — 1 temporary and now ended. First: Sam Okafor.',
        ], $bells($fireSafety));
        $this->assertEqualsCanonicalizing([
            '1 building certificate to renew or put right — 1 expired or unsatisfactory. First: Building C Gas safety.',
            '1 extraction system to examine or repair — 1 failed. First: LEV 2.',
            '1 safety role short of cover today — First: Building C Fire marshal.',
        ], $bells($facilities));
        $this->assertEqualsCanonicalizing([
            '1 racking run to inspect or repair — 1 with red damage, to keep out of use. First: AISLE 4.',
            '1 forklift off the road after a failed check — First: FLT 2.',
            '1 forklift licence expired or due for a refresher — 1 expired. First: Derek Lamar.',
        ], $bells($warehouse));

        // Weekly, except safety role cover, which is checked each day.
        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
        $this->travelTo('2026-12-11 07:00:00');
        $this->artisan('reminders:send');
        $this->assertCount(4, $bells($facilities));
        $this->assertCount(3, $bells($warehouse));
    }

    public function test_people_registers_remind_hr_fleet_training_and_managers(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $hr = User::factory()->withPermissions('right_to_work.edit', 'health_surveillance.edit', 'probation.view_all')->create();
        $fleet = User::factory()->withPermissions('driving_licences.edit')->create();
        $trainer = User::factory()->withPermissions('training_requests.manage')->create();
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'started_on' => '2025-11-01', 'manager_id' => $priya->id]);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        foreach (User::whereKeyNot($sam->id)->get() as $person) {
            RightToWorkCheck::create(['user_id' => $person->id, 'checked_on' => '2026-01-05', 'method' => 'manual', 'document' => 'passport_uk']);
        }

        VehicleBooking::create(['vehicle_id' => Vehicle::factory()->create()->id, 'user_id' => $tom->id, 'starts_at' => '2026-12-14 09:00', 'ends_at' => '2026-12-14 17:00', 'purpose' => 'Site visit']);
        HealthSurveillanceEnrolment::create(['user_id' => $sam->id, 'kind' => 'hearing']);
        Probation::create(['user_id' => $sam->id, 'starts_on' => '2026-09-01', 'midpoint_on' => '2026-12-01', 'ends_on' => '2027-03-01']);
        TrainingRequest::create(['user_id' => $sam->id, 'title' => 'Forklift novice', 'reason' => 'Goods-in', 'status' => 'pending']);
        TrainingRequest::create(['user_id' => $tom->id, 'title' => 'First aid at work', 'reason' => 'Nights', 'status' => 'approved', 'decided_at' => now()]);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing([
            '1 right-to-work check missing or due a follow-up — 1 missing or run out. First: Sam Okafor.',
            '1 health check to arrange or follow up — 1 overdue, never done or referred. First: Sam Okafor hearing (audiometry).',
            '1 probation with a review due — First: Sam Okafor.',
        ], $bells($hr));
        $this->assertSame(['1 driver needing a licence check — 1 overdue, missing or not to drive. First: Tom Achebe.'], $bells($fleet));
        $this->assertSame(['1 approved training request to book — First: Tom Achebe First aid at work.'], $bells($trainer));
        $this->assertEqualsCanonicalizing([
            'Sam Okafor’s midpoint probation review is due — Talk through how they’re getting on and write it up.',
            'Sam Okafor asked for training: Forklift novice — Approve or decline it.',
            '1 person in your team is overdue an appraisal or one-to-one — First: Sam Okafor.',
        ], $bells($priya));
        $this->assertSame([], $bells($sam));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
    }

    public function test_timesheets_shift_swaps_and_events_send_reminders(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $planner = User::factory()->withPermissions('shifts.edit')->create();
        $approver = User::factory()->withPermissions('timesheets.approve')->create();
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'manager_id' => $priya->id]);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        Timesheet::create(['user_id' => $tom->id, 'week_starts_on' => '2026-11-30', 'status' => 'draft']);
        Timesheet::create(['user_id' => $tom->id, 'week_starts_on' => '2026-12-07', 'status' => 'draft']);
        Timesheet::create(['user_id' => $tom->id, 'week_starts_on' => '2026-11-23', 'status' => 'submitted', 'submitted_at' => '2026-12-07 17:00']);
        Timesheet::create(['user_id' => $sam->id, 'week_starts_on' => '2026-11-23', 'status' => 'submitted', 'submitted_at' => '2026-12-09 17:00']);
        $soon = Shift::create(['user_id' => $sam->id, 'starts_at' => '2026-12-11 06:00', 'ends_at' => '2026-12-11 14:00']);
        $later = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-18 06:00', 'ends_at' => '2026-12-18 14:00']);
        ShiftSwap::create(['shift_id' => $soon->id, 'from_user_id' => $sam->id, 'status' => 'offered']);
        ShiftSwap::create(['shift_id' => $later->id, 'from_user_id' => $tom->id, 'taken_by_id' => $sam->id, 'status' => 'taken']);
        $event = CompanyEvent::create(['title' => 'Summer barbecue', 'location' => 'Yard', 'starts_at' => '2026-12-11 16:00']);
        $event->signups()->create(['user_id' => $priya->id, 'status' => 'going']);
        $event->signups()->create(['user_id' => $sam->id, 'status' => 'waitlist']);
        CompanyEvent::create(['title' => 'Called off', 'starts_at' => '2026-12-11 12:00', 'cancelled_at' => now()])->signups()->create(['user_id' => $tom->id, 'status' => 'going']);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertSame(['Submit your timesheet for the week of 30 Nov — It’s still a draft, so it can’t be approved.'], $bells($tom));
        $this->assertEqualsCanonicalizing([
            'Tom Achebe’s timesheet is waiting for approval — Week of 23 Nov, submitted 7 Dec.',
            'Tomorrow: Summer barbecue — 16:00 at Yard. Can’t make it? Let the next person have your place.',
        ], $bells($priya));
        $this->assertSame([], $bells($approver));
        $this->assertSame(['Shift swap to approve: Fri 18 Dec — Sam Okafor has taken Tom Achebe’s shift.'], $bells($planner));
        $this->assertSame(['Nobody has taken your shift on Fri 11 Dec yet — It’s still yours unless someone takes it and a rota planner approves.'], $bells($sam));

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(2, $bells($priya));
    }

    public function test_security_registers_remind_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $guard = User::factory()->withPermissions('lockups.edit', 'alarms.edit', 'contractors.edit')->create();
        $cctv = User::factory()->withPermissions('cctv.manage')->create();
        $fleet = User::factory()->withPermissions('penalty_charges.edit')->create();
        $host = User::factory()->create();

        $warehouse = Building::factory()->create(['name' => 'Warehouse']);
        $office = Building::factory()->create(['name' => 'Office']);
        Building::factory()->create(['name' => 'Annex']);
        LockupCheck::create(['building_id' => $warehouse->id, 'checked_at' => '2026-12-08 18:00', 'alarm_set' => true]);
        LockupCheck::create(['building_id' => $office->id, 'checked_at' => '2026-12-08 18:00', 'alarm_set' => true]);
        LockupCheck::create(['building_id' => $office->id, 'checked_at' => '2026-12-09 18:00', 'alarm_set' => true]);

        AlarmActivation::create(['building_id' => $warehouse->id, 'activated_at' => '2026-12-07 02:10', 'cause' => 'unknown']);
        AlarmActivation::create(['building_id' => $warehouse->id, 'activated_at' => '2026-12-09 02:10', 'cause' => 'unknown']);
        AlarmActivation::create(['building_id' => $office->id, 'activated_at' => '2026-12-07 03:00', 'cause' => 'false_alarm']);

        CctvRequest::create(['requested_by_id' => $host->id, 'reason' => 'incident', 'cameras' => 'Goods in', 'footage_from' => '2026-12-06 02:00', 'footage_to' => '2026-12-06 03:00', 'status' => 'pending'])
            ->forceFill(['created_at' => '2026-12-07 09:00'])->save();
        CctvRequest::create(['requested_by_id' => $host->id, 'reason' => 'incident', 'cameras' => 'Car park', 'footage_from' => '2026-12-09 02:00', 'footage_to' => '2026-12-09 03:00', 'status' => 'pending']);
        CctvRequest::create(['requested_by_id' => $host->id, 'reason' => 'insurance', 'cameras' => 'Yard', 'footage_from' => '2026-11-01 02:00', 'footage_to' => '2026-11-01 03:00', 'status' => 'released', 'released_to' => 'Acme Insurance', 'released_at' => '2026-11-03 10:00', 'keep_until' => '2026-12-09']);

        ContractorVisit::create(['company' => 'Kestrel Roofing', 'contact_name' => 'Jo Price', 'work' => 'Gutters', 'host_id' => $host->id, 'signed_in_at' => '2026-12-08 08:00', 'rams_checked' => true, 'inducted' => true]);
        ContractorVisit::create(['company' => 'Late Sparks', 'contact_name' => 'Mo Reid', 'work' => 'Lighting', 'signed_in_at' => '2026-12-09 07:30', 'rams_checked' => true, 'inducted' => true]);
        ContractorVisit::create(['company' => 'Early Glazing', 'contact_name' => 'Ali Shah', 'work' => 'Windows', 'signed_in_at' => '2026-12-10 06:30', 'rams_checked' => true, 'inducted' => true]);

        PenaltyCharge::create(['registration' => 'KE21STR', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN1', 'issued_on' => '2026-11-28', 'offence' => 'Parking', 'amount_cents' => 7000, 'discounted_cents' => 3500, 'discount_until' => '2026-12-12', 'status' => 'open']);
        PenaltyCharge::create(['registration' => 'KE22STR', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN2', 'issued_on' => '2026-11-01', 'offence' => 'Parking', 'amount_cents' => 7000, 'due_on' => '2026-12-01', 'status' => 'open']);
        PenaltyCharge::create(['registration' => 'KE23STR', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN3', 'issued_on' => '2026-11-01', 'offence' => 'Parking', 'amount_cents' => 7000, 'due_on' => '2026-12-01', 'status' => 'appealed']);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing([
            'No lock-up recorded on Wed 9 Dec — Warehouse is usually locked up and checked.',
            'Why did the alarm go off at Warehouse? — On Mon 7 Dec, 02:10. False alarms count towards losing police response, so record the cause.',
            'Kestrel Roofing is still signed in — Since Tue 8 Dec, 08:00. Sign them out, or the fire roll call will look for them.',
            'Late Sparks is still signed in — Since Wed 9 Dec, 07:30. Sign them out, or the fire roll call will look for them.',
        ], $bells($guard));
        $this->assertEqualsCanonicalizing([
            'CCTV request waiting for a decision: Goods in — The recorder overwrites footage from 6 Dec on 6 Jan.',
            'Delete the CCTV copy given to Acme Insurance — It was to be kept until 9 Dec 2026.',
        ], $bells($cctv));
        $this->assertSame(['Kestrel Roofing is still signed in — Since Tue 8 Dec, 08:00. Sign them out, or the fire roll call will look for them.'], $bells($host));
        $this->assertEqualsCanonicalizing([
            'Pay PCN1 by 12 Dec for the discount — £35.00 to Council.',
            'PCN2 for KE22STR is overdue — £70.00 to Council.',
        ], $bells($fleet));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
    }

    public function test_logistics_registers_remind_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $buyer = User::factory()->withPermissions('discrepancies.edit', 'supplier_returns.edit', 'packaging.edit', 'customer_returns.edit')->create();
        $courierDesk = User::factory()->withPermissions('couriers.edit')->create();
        $yardLead = User::factory()->withPermissions('yard.edit')->create();
        $storeman = User::factory()->withPermissions('stock.adjust')->create();
        $requester = User::factory()->create();

        $nordic = Supplier::factory()->create(['name' => 'Nordic Tools']);
        DeliveryDiscrepancy::create(['supplier_id' => $nordic->id, 'received_on' => '2026-11-28', 'kind' => 'damaged', 'item' => 'Drill bits', 'status' => 'raised', 'raised_on' => '2026-12-01']);
        DeliveryDiscrepancy::create(['supplier_id' => $nordic->id, 'received_on' => '2026-12-04', 'kind' => 'short', 'item' => 'Gloves', 'status' => 'raised', 'raised_on' => '2026-12-05']);
        DeliveryDiscrepancy::create(['supplier_id' => $nordic->id, 'received_on' => '2026-11-01', 'kind' => 'short', 'item' => 'Tape', 'status' => 'open']);

        $authorised = SupplierReturn::create(['supplier_id' => $nordic->id, 'reason' => 'damaged', 'status' => 'authorised', 'authorised_on' => '2026-12-01']);
        $sentBack = SupplierReturn::create(['supplier_id' => $nordic->id, 'reason' => 'damaged', 'status' => 'sent', 'sent_on' => '2026-10-20']);
        SupplierReturn::create(['supplier_id' => $nordic->id, 'reason' => 'damaged', 'status' => 'sent', 'sent_on' => '2026-11-20']);

        $pallet = PackagingType::create(['name' => 'CHEP pallet', 'deposit_cents' => 800]);
        PackagingMovement::create(['packaging_type_id' => $pallet->id, 'counterparty' => 'Acme Foods', 'direction' => 'in', 'quantity' => 10, 'moved_on' => '2026-09-01']);
        PackagingMovement::create(['packaging_type_id' => $pallet->id, 'counterparty' => 'Brook Dairy', 'direction' => 'out', 'quantity' => 4, 'moved_on' => '2026-12-01']);

        $parcel = ['requested_by_id' => $requester->id, 'address' => '1 High Street', 'postcode' => 'BA1 1AA', 'contents' => 'Papers', 'parcels' => 1, 'service' => 'standard'];
        $mill = CourierBooking::create([...$parcel, 'recipient' => 'Mill Ltd', 'status' => 'requested', 'needed_by' => '2026-12-11']);
        $mill->forceFill(['created_at' => '2026-12-09 15:00'])->save();
        CourierBooking::create([...$parcel, 'recipient' => 'Fresh Ltd', 'status' => 'requested']);
        $quay = CourierBooking::create([...$parcel, 'recipient' => 'Quay Ltd', 'status' => 'booked', 'carrier' => 'dpd', 'collection_on' => '2026-12-09']);
        $slow = CourierBooking::create([...$parcel, 'recipient' => 'Slow Ltd', 'status' => 'collected', 'carrier' => 'ups', 'collection_on' => '2026-12-01']);

        $warehouse = Building::factory()->create(['name' => 'Warehouse']);
        $trailer = ['building_id' => $warehouse->id, 'purpose' => 'inbound', 'load' => 'loaded'];
        YardTrailer::create([...$trailer, 'trailer_number' => 'TR 100', 'haulier' => 'Haulfast', 'arrived_at' => '2026-12-07 06:00']);
        YardTrailer::create([...$trailer, 'trailer_number' => 'TR 200', 'haulier' => 'Haulfast', 'arrived_at' => '2026-12-09 06:00']);
        YardTrailer::create([...$trailer, 'trailer_number' => 'TR 300', 'haulier' => 'Haulfast', 'arrived_at' => '2026-12-01 06:00', 'departed_at' => '2026-12-02 06:00']);

        $sealant = StockItem::factory()->create(['name' => 'Fire sealant', 'unit' => 'tubes', 'min_level' => 0]);
        $store = Warehouse::factory()->create(['name' => 'Main store']);
        $batch = ['stock_item_id' => $sealant->id, 'warehouse_id' => $store->id, 'received_on' => '2026-06-01'];
        StockBatch::create([...$batch, 'lot_number' => 'A0', 'expires_on' => '2026-12-09', 'quantity' => 2]);
        StockBatch::create([...$batch, 'lot_number' => 'A1', 'expires_on' => '2026-12-15', 'quantity' => 4]);
        StockBatch::create([...$batch, 'lot_number' => 'A2', 'expires_on' => '2026-12-15', 'quantity' => 0]);
        StockBatch::create([...$batch, 'lot_number' => 'A3', 'expires_on' => '2027-03-01', 'quantity' => 6]);

        $expected = CustomerReturn::create(['customer' => 'Hillside Clinic', 'reason' => 'faulty', 'item' => 'Filter', 'quantity' => 1, 'status' => 'expected']);
        $expected->forceFill(['created_at' => '2026-11-20 10:00'])->save();
        $cameBack = CustomerReturn::create(['customer' => 'Bay Cafe', 'reason' => 'faulty', 'item' => 'Kettle', 'quantity' => 1, 'status' => 'received', 'received_on' => '2026-12-05']);
        CustomerReturn::create(['customer' => 'Hill Farm', 'reason' => 'faulty', 'item' => 'Kettle', 'quantity' => 1, 'status' => 'received', 'received_on' => '2026-12-09']);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing([
            'Chase Nordic Tools about Drill bits — Raised with them on 1 Dec and not put right yet.',
            "Send {$authorised->number()} back to Nordic Tools — They authorised it on 1 Dec.",
            "No credit yet for {$sentBack->number()} from Nordic Tools — Sent back on 20 Oct.",
            'We still hold 10 CHEP pallet from Acme Foods — Nothing has moved since 1 Sep 2026; £80.00 in deposits.',
            "{$expected->number()} from Hillside Clinic hasn’t arrived — Expected since 20 Nov. Chase the customer, or cancel it.",
            "Inspect {$cameBack->number()} from Bay Cafe — It came back on 5 Dec.",
        ], $bells($buyer));
        $this->assertEqualsCanonicalizing([
            "Book a courier for {$mill->number()} to Mill Ltd — Asked for on 9 Dec, needed by 11 Dec.",
            "{$quay->number()} to Quay Ltd wasn’t collected — DPD was booked to collect it on 9 Dec.",
            "Chase UPS about {$slow->number()} — Collected on 1 Dec and not delivered to Slow Ltd yet.",
        ], $bells($courierDesk));
        $this->assertEqualsCanonicalizing([
            "{$quay->number()} to Quay Ltd wasn’t collected — DPD was booked to collect it on 9 Dec.",
            "Chase UPS about {$slow->number()} — Collected on 1 Dec and not delivered to Slow Ltd yet.",
        ], $bells($requester));
        $this->assertSame(['TR 100 has been in the yard since Mon 7 Dec — Haulfast at Warehouse. Send it on, or ask the haulier to collect it.'], $bells($yardLead));
        $this->assertEqualsCanonicalizing([
            'Lot A0 of Fire sealant has expired — 2 tubes left in Main store.',
            'Lot A1 of Fire sealant expires on 15 Dec — 4 tubes left in Main store.',
        ], $bells($storeman));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.');
    }

    public function test_finance_registers_remind_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $buyer = User::factory()->withPermissions('purchase_requests.manage')->create();
        $it = User::factory()->withPermissions('subscriptions.edit')->create();
        $insurer = User::factory()->withPermissions('insurance.edit')->create();
        $giftManager = User::factory()->withPermissions('gifts.manage')->create();
        $hr = User::factory()->withPermissions('interests.manage')->create();
        $owner = User::factory()->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $holder = User::factory()->create();

        $ladder = PurchaseRequest::create(['requested_by_id' => $sam->id, 'item' => 'Ladder', 'quantity' => 1, 'reason' => 'Loft', 'status' => 'pending']);
        $ladder->forceFill(['created_at' => '2026-12-01 09:00'])->save();
        PurchaseRequest::create(['requested_by_id' => $sam->id, 'item' => 'Gloves', 'quantity' => 2, 'reason' => 'Yard', 'status' => 'pending'])->forceFill(['created_at' => '2026-12-09 09:00'])->save();

        $card = CompanyCard::create(['holder_id' => $holder->id, 'name' => 'Visa', 'last_four' => '4421']);
        $line = ['company_card_id' => $card->id, 'amount_cents' => 1800, 'category' => 'travel'];
        CardTransaction::create([...$line, 'merchant' => 'Trainline', 'spent_on' => '2026-11-30', 'status' => 'unexplained'])->forceFill(['created_at' => '2026-12-01 09:00'])->save();
        CardTransaction::create([...$line, 'merchant' => 'Hotel', 'spent_on' => '2026-11-18', 'status' => 'queried'])->forceFill(['created_at' => '2026-11-20 09:00'])->save();
        CardTransaction::create([...$line, 'merchant' => 'Taxi', 'spent_on' => '2026-12-07', 'status' => 'unexplained'])->forceFill(['created_at' => '2026-12-08 09:00'])->save();

        $subscription = ['category' => 'productivity', 'billing' => 'monthly', 'cost_cents' => 10000, 'auto_renews' => true, 'notice_days' => 30, 'status' => 'active', 'owner_id' => $owner->id];
        SoftwareSubscription::create([...$subscription, 'name' => 'Chat tool', 'renews_on' => '2027-01-15', 'seats_total' => 10, 'seats_used' => 5]);
        SoftwareSubscription::create([...$subscription, 'name' => 'Old CRM', 'renews_on' => '2026-12-01']);
        SoftwareSubscription::create([...$subscription, 'name' => 'Design suite', 'renews_on' => '2027-06-01']);
        SoftwareSubscription::create([...$subscription, 'name' => 'Gone', 'renews_on' => '2026-11-01', 'status' => 'cancelled', 'cancelled_on' => '2026-10-01']);

        $policy = ['premium_cents' => 1840000, 'starts_on' => '2026-01-01', 'owner_id' => $owner->id];
        $property = InsurancePolicy::create([...$policy, 'kind' => 'property', 'insurer' => 'Harbour Mutual', 'policy_number' => 'HM-1', 'ends_on' => '2027-01-20']);
        InsurancePolicy::create([...$policy, 'kind' => 'motor', 'insurer' => 'Roadwise', 'policy_number' => 'RW-1', 'ends_on' => '2026-12-20']);
        InsurancePolicy::create([...$policy, 'kind' => 'cyber', 'insurer' => 'Cyber Co', 'policy_number' => 'CC-1', 'ends_on' => '2026-12-01']);
        InsurancePolicy::create([...$policy, 'kind' => 'goods', 'insurer' => 'Old Co', 'policy_number' => 'OC-1', 'ends_on' => '2026-09-01']);
        $property->claims()->create(['incident_on' => '2026-10-01', 'description' => 'Burst pipe in the store.', 'status' => 'open', 'recorded_by_id' => $sam->id]);
        $property->claims()->create(['incident_on' => '2026-11-01', 'description' => 'Roof leak.', 'status' => 'submitted', 'submitted_on' => '2026-11-20']);

        $gift = ['user_id' => $sam->id, 'direction' => 'received', 'kind' => 'gift', 'description' => 'Whisky', 'value_cents' => 8000, 'occurred_on' => '2026-11-20'];
        Gift::create([...$gift, 'counterparty' => 'Brightline IT', 'status' => 'pending'])->forceFill(['created_at' => '2026-12-01 09:00'])->save();
        Gift::create([...$gift, 'counterparty' => 'Nordic Fixings', 'status' => 'declined', 'decided_at' => '2026-11-25 10:00', 'decision_note' => 'No']);
        Gift::create([...$gift, 'counterparty' => 'CleanCo', 'status' => 'declined', 'decided_at' => '2026-12-08 10:00', 'decision_note' => 'No']);

        InterestDeclaration::create(['user_id' => $sam->id, 'kind' => 'family', 'party' => 'Kestrel', 'details' => 'Brother'])->forceFill(['created_at' => '2026-12-01 09:00'])->save();
        InterestConfirmation::create(['user_id' => $holder->id, 'confirmed_on' => '2025-11-01']);
        InterestConfirmation::create(['user_id' => $it->id, 'confirmed_on' => '2026-06-01']);

        $this->artisan('reminders:send')->assertSuccessful();
        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertSame(["{$ladder->number()} is still waiting — 1 × Ladder for Sam Okafor, asked for on 1 Dec."], $bells($buyer));
        $this->assertEqualsCanonicalizing([
            'Explain your card payment to Trainline — £18.00 on 30 Nov.',
            'Explain your card payment to Hotel — £18.00 on 18 Nov, queried by finance.',
            'Confirm your declarations of interest — You last confirmed on 1 Nov 2025; it’s needed once a year.',
        ], $bells($holder));
        $subscriptions = [
            'Keep Chat tool? — It renews itself on 15 Jan; give notice by 16 Dec to stop it. £1,200.00 a year, and only 5 of 10 licences are used.',
            'Did Old CRM renew? — It was due to renew on 1 Dec. Mark it renewed or cancelled.',
        ];
        $this->assertEqualsCanonicalizing($subscriptions, $bells($it));
        $insurance = [
            'Buildings and contents · Harbour Mutual renews on 20 Jan — Policy HM-1, £18,400.00 last year. Get the renewal terms in.',
            'Motor fleet · Roadwise renews on 20 Dec — Policy RW-1, £18,400.00 last year. Get the renewal terms in.',
            'Cyber · Cyber Co has ended — Policy CC-1 ended on 1 Dec. Record the renewal, or the cover that replaced it.',
            'Submit the claim to Harbour Mutual — Burst pipe in the store. Happened on 1 Oct.',
        ];
        $this->assertEqualsCanonicalizing($insurance, $bells($insurer));
        $this->assertEqualsCanonicalizing([...$subscriptions, ...$insurance], $bells($owner));
        $this->assertSame(['Decide on Sam Okafor’s gift — Gift from Brightline IT, £80.00, declared on 1 Dec.'], $bells($giftManager));
        $this->assertSame(['Review Sam Okafor’s declaration of interest — Family or close friend there: Kestrel, declared on 1 Dec.'], $bells($hr));
        $this->assertEqualsCanonicalizing([
            'Submit the claim to Harbour Mutual — Burst pipe in the store. Happened on 1 Oct.',
            'Give back the gift from Nordic Fixings — It was declined on 25 Nov. Mark the day you gave it back.',
            'Confirm your declarations of interest — Please confirm that what you’ve declared is up to date.',
        ], $bells($sam));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.')->assertSuccessful();
    }

    public function test_governance_registers_remind_whoever_looks_after_them_and_keep_concerns_anonymous(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $privacy = User::factory()->withPermissions('data_requests.edit', 'breaches.manage')->create();
        $assignee = User::factory()->create();
        $handler = User::factory()->withPermissions('whistleblowing.manage')->create();
        $raisedOne = User::factory()->withPermissions('whistleblowing.manage')->create();
        $complaints = User::factory()->withPermissions('complaints.edit', 'audits.edit', 'legal.edit')->create();
        $owner = User::factory()->create();

        $copyRequest = DataRequest::create(['kind' => 'access', 'requester_name' => 'Jordan Ellis', 'received_on' => '2026-11-17', 'details' => 'X', 'status' => 'open', 'assigned_to_id' => $assignee->id]);
        $erasure = DataRequest::create(['kind' => 'erasure', 'requester_name' => 'Pat Doyle', 'received_on' => '2026-11-05', 'details' => 'X', 'status' => 'open']);
        DataRequest::create(['kind' => 'access', 'requester_name' => 'Lee Hart', 'received_on' => '2026-10-01', 'identity_requested_on' => '2026-10-02', 'details' => 'X', 'status' => 'open']);

        $breach = ['description' => 'X', 'status' => 'open'];
        DataBreach::create([...$breach, 'title' => 'Payroll file emailed out', 'discovered_at' => '2026-12-09 10:00:00']);
        $visitorBook = DataBreach::create([...$breach, 'title' => 'Visitor book left out', 'discovered_at' => '2026-12-07 09:00:00', 'risk' => 'risk', 'handled_by_id' => $assignee->id]);
        $laptop = DataBreach::create([...$breach, 'title' => 'Laptop stolen', 'discovered_at' => '2026-12-01 09:00:00']);
        DataBreach::create([...$breach, 'title' => 'Wrong address on a letter', 'discovered_at' => '2026-12-01 09:00:00', 'risk' => 'unlikely']);

        RetentionRule::create(['record' => 'Accident book', 'category' => 'health_safety', 'keep_months' => 36, 'from_event' => 'the last entry', 'disposal' => 'shred', 'dispose_every_months' => 12, 'owner_id' => $owner->id, 'last_reviewed_on' => '2025-11-01'])->forceFill(['created_at' => '2025-01-01 09:00'])->save();
        RetentionRule::create(['record' => 'CCTV footage', 'category' => 'security', 'keep_months' => 1, 'from_event' => 'recording', 'disposal' => 'delete', 'owner_id' => $owner->id, 'last_reviewed_on' => '2026-06-01']);

        $concern = ['category' => 'safety', 'details' => 'Secret details', 'status' => 'received'];
        WhistleblowingReport::create([...$concern, 'reference' => 'WB-AAA111', 'summary' => 'Secret one', 'anonymous' => true])->forceFill(['created_at' => '2026-12-04 09:00'])->save();
        WhistleblowingReport::create([...$concern, 'reference' => 'WB-BBB222', 'summary' => 'Secret two', 'reporter_id' => $raisedOne->id])->forceFill(['created_at' => '2026-11-20 09:00'])->save();
        WhistleblowingReport::create([...$concern, 'reference' => 'WB-CCC333', 'summary' => 'Secret three', 'anonymous' => true, 'status' => 'investigating', 'acknowledged_at' => '2026-09-15 10:00', 'handler_id' => $handler->id])->forceFill(['created_at' => '2026-09-14 09:00'])->save();

        $complaint = ['received_on' => '2026-12-07', 'channel' => 'phone', 'category' => 'staff', 'details' => 'X', 'status' => 'open'];
        $rudeDriver = Complaint::create([...$complaint, 'complainant' => 'Kestrel Foods', 'summary' => 'Rude driver', 'owner_id' => $owner->id]);
        $latePallets = Complaint::create([...$complaint, 'complainant' => 'Ann Bell', 'summary' => 'Late pallets', 'received_on' => '2026-11-09', 'acknowledged_on' => '2026-11-10']);

        Audit::create(['title' => 'Fire safety', 'planned_on' => '2026-12-15', 'status' => 'planned', 'lead_auditor_id' => $owner->id]);
        Audit::create(['title' => 'Key register', 'planned_on' => '2026-12-01', 'status' => 'planned']);
        Audit::create(['title' => 'Stock', 'planned_on' => '2027-03-01', 'status' => 'planned', 'lead_auditor_id' => $owner->id]);
        $done = Audit::create(['title' => 'Waste', 'planned_on' => '2026-11-01', 'done_on' => '2026-11-01', 'status' => 'done']);
        AuditFinding::create(['audit_id' => $done->id, 'kind' => 'minor', 'description' => 'Skip labels missing.', 'owner_id' => $owner->id, 'due_on' => '2026-12-05']);
        AuditFinding::create(['audit_id' => $done->id, 'kind' => 'minor', 'description' => 'Bins overfull.', 'owner_id' => $owner->id, 'due_on' => '2026-12-20']);

        $evaluated = LegalRequirement::create(['title' => 'Equality Act 2010', 'area' => 'employment', 'applies_how' => 'X', 'evaluate_every_months' => 12, 'owner_id' => $owner->id]);
        $evaluated->evaluations()->create(['evaluated_on' => '2025-12-20', 'result' => 'compliant']);
        LegalRequirement::create(['title' => 'Building Safety Act 2022', 'area' => 'fire', 'applies_how' => 'X', 'evaluate_every_months' => 12]);

        $plan = ContinuityPlan::create(['title' => 'Loss of power', 'scenario' => 'X', 'owner_id' => $owner->id, 'recovery_hours' => 4, 'first_steps' => 'X', 'test_every_months' => 12]);
        $plan->exercises()->create(['tested_on' => '2025-11-01', 'kind' => 'desk', 'result' => 'passed', 'notes' => 'X']);

        $this->artisan('reminders:send')->assertSuccessful();

        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing(["Answer {$copyRequest->reference()} by 17 Dec — A copy of their data from Jordan Ellis.", "Report {$visitorBook->reference()} to the regulator by 10 Dec 09:00 — Visitor book left out. Found 7 Dec 09:00."], $bells($assignee));
        $this->assertEqualsCanonicalizing([
            "{$erasure->reference()} is overdue — Erase their data from Pat Doyle, due on 5 Dec.",
            "Report {$visitorBook->reference()} to the regulator by 10 Dec 09:00 — Visitor book left out. Found 7 Dec 09:00.",
            "Assess {$laptop->reference()}: the 72 hours are up — Laptop stolen. Found 1 Dec 09:00.",
        ], $bells($privacy));
        $this->assertEqualsCanonicalizing([
            'Acknowledge concern WB-AAA111 by 11 Dec — Whoever raised it should hear within 7 days that it has been received.',
            'Concern WB-BBB222 hasn’t been acknowledged — Whoever raised it should hear within 7 days that it has been received.',
            'Give feedback on concern WB-CCC333 by 15 Dec — Whoever raised it should hear what is being done within 3 months of it being acknowledged.',
        ], $bells($handler));
        $this->assertSame(['Acknowledge concern WB-AAA111 by 11 Dec — Whoever raised it should hear within 7 days that it has been received.'], $bells($raisedOne));
        $this->assertStringNotContainsString('Secret', implode(' ', [...$bells($handler), ...$bells($raisedOne)]));
        $this->assertEqualsCanonicalizing([
            "{$latePallets->reference()} is past its response date — Late pallets, from Ann Bell.",
            'Record the Key register audit — It was planned for 1 Dec. Record what was found, or cancel it.',
            'Evaluate compliance with Building Safety Act 2022 — It’s due now.',
        ], $bells($complaints));
        $this->assertEqualsCanonicalizing([
            'Review the retention rule for Accident book — Keep '.RetentionRule::periodLabel(36).' from the last entry. Check it still holds and mark it reviewed.',
            'Time to dispose of old Accident book — Anything older than '.RetentionRule::periodLabel(36).' from the last entry: confidential shredding. Record it once done.',
            "Acknowledge {$rudeDriver->reference()} — Rude driver, from Kestrel Foods. It should have been acknowledged by 9 Dec.",
            'Fire safety audit on Tue 15 Dec — Get the evidence together and tell the people being audited.',
            'Close the finding from the Waste audit — Skip labels missing. Due on 5 Dec.',
            'Evaluate compliance with Equality Act 2010 — Due by 20 Dec.',
            'Test the continuity plan: Loss of power — It’s due now. Recovery target: 4 hours.',
        ], $bells($owner));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.')->assertSuccessful();
    }

    public function test_it_and_plant_registers_remind_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $it = User::factory()->withPermissions('changes.manage', 'access_reviews.edit', 'renewals.edit', 'backups.edit', 'outages.manage')->create();
        $otherIt = User::factory()->withPermissions('changes.manage')->create();
        $plant = User::factory()->withPermissions('fgas.edit', 'pressure.edit')->create();
        $requester = User::factory()->create();
        $reviewer = User::factory()->create();
        $owner = User::factory()->create();

        $change = ['kind' => 'normal', 'description' => 'X', 'reason' => 'X', 'risk' => 'medium', 'impact' => 'X'];
        $firewall = ChangeRequest::create([...$change, 'title' => 'Upgrade firewall', 'system' => 'Firewall', 'starts_at' => '2026-12-10 18:00', 'ends_at' => '2026-12-10 20:00', 'status' => 'pending', 'requested_by_id' => $requester->id]);
        $patch = ChangeRequest::create([...$change, 'title' => 'Patch the WMS', 'system' => 'WMS', 'starts_at' => '2026-12-09 18:00', 'ends_at' => '2026-12-09 20:00', 'status' => 'pending', 'requested_by_id' => $it->id]);
        ChangeRequest::create([...$change, 'title' => 'Later', 'system' => 'WMS', 'starts_at' => '2026-12-20 18:00', 'ends_at' => '2026-12-20 20:00', 'status' => 'pending', 'requested_by_id' => $requester->id]);
        $switch = ChangeRequest::create([...$change, 'title' => 'Swap the switch', 'system' => 'Network', 'starts_at' => '2026-12-09 18:00', 'ends_at' => '2026-12-09 20:00', 'status' => 'approved', 'requested_by_id' => $requester->id]);

        AccessReview::create(['system' => 'Finance', 'reviewer_id' => $reviewer->id, 'due_on' => '2026-12-15', 'status' => 'open']);
        AccessReview::create(['system' => 'WMS', 'due_on' => '2026-12-01', 'status' => 'open']);
        AccessReview::create(['system' => 'HR', 'reviewer_id' => $reviewer->id, 'due_on' => '2027-02-01', 'status' => 'open']);

        ItRenewal::create(['kind' => 'domain', 'name' => 'example.com', 'expires_on' => '2026-12-30', 'auto_renews' => false, 'owner_id' => $owner->id, 'status' => 'active']);
        ItRenewal::create(['kind' => 'certificate', 'name' => 'shop.example.com', 'expires_on' => '2026-12-25', 'auto_renews' => true, 'status' => 'active']);
        ItRenewal::create(['kind' => 'certificate', 'name' => 'portal.example.com', 'expires_on' => '2026-12-05', 'auto_renews' => false, 'status' => 'active']);

        BackupJob::create(['name' => 'WMS database', 'covers' => 'X', 'destination' => 'Cloud', 'frequency' => 'daily', 'restore_test_every_months' => 3, 'owner_id' => $owner->id, 'status' => 'active'])->forceFill(['created_at' => '2026-12-01 09:00'])->save();
        $fine = BackupJob::create(['name' => 'File server', 'covers' => 'X', 'destination' => 'NAS', 'frequency' => 'weekly', 'restore_test_every_months' => 6, 'status' => 'active']);
        $fine->checks()->create(['checked_on' => '2026-12-08', 'kind' => 'backup', 'result' => 'ok']);
        $fine->checks()->create(['checked_on' => '2026-11-01', 'kind' => 'restore', 'result' => 'ok']);

        ServiceOutage::create(['service' => 'Email', 'impact' => 'down', 'summary' => 'X', 'started_at' => '2026-12-08 09:00', 'status' => 'open']);
        ServiceOutage::create(['service' => 'VPN', 'impact' => 'degraded', 'summary' => 'X', 'started_at' => '2026-12-10 06:00', 'status' => 'open']);

        $unit = fn (string $reference, string $name, float $kg) => FgasUnit::create(['reference' => $reference, 'name' => $name, 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => $kg]);
        $unit('AC 1', 'Server room', 4.2)->checks()->create(['checked_on' => '2025-12-20', 'engineer' => 'X', 'leak_found' => false]);
        $unit('AC 2', 'Office VRF', 28)->checks()->create(['checked_on' => '2026-11-01', 'engineer' => 'X', 'leak_found' => true, 'notes' => 'Joint']);
        $unit('HP 1', 'Canteen', 1);

        $system = fn (string $reference, string $name) => PressureSystem::create(['reference' => $reference, 'name' => $name, 'kind' => 'compressor', 'scheme_ref' => 'W-'.$reference, 'scheme_by' => 'Sentinel', 'exam_months' => 26]);
        $system('PS 1', 'Compressor')->examinations()->create(['examined_on' => '2024-10-20', 'examiner' => 'X', 'result' => 'safe']);
        $system('PS 2', 'Receiver')->examinations()->create(['examined_on' => '2026-12-01', 'examiner' => 'X', 'result' => 'repairs', 'repairs_by' => '2026-12-15', 'findings' => 'Drain valve seized.']);
        $system('PS 3', 'Boiler')->examinations()->create(['examined_on' => '2024-01-01', 'examiner' => 'X', 'result' => 'unsafe', 'findings' => 'Valve']);

        $this->artisan('reminders:send')->assertSuccessful();

        $bells = fn (User $user): array => $user->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all();
        $this->assertEqualsCanonicalizing([
            "{$firewall->reference()} starts 10 Dec 18:00 and isn’t approved yet — Upgrade firewall (Firewall).",
            'The WMS access review is overdue — Keep, remove or change each account, then complete it.',
            'portal.example.com has expired — TLS certificate. Renew it and record the new expiry date.',
            'Email is still not working — Down since 8 Dec 09:00. Post an update, or resolve it if it’s fixed.',
        ], $bells($it));
        $this->assertEqualsCanonicalizing([
            "{$firewall->reference()} starts 10 Dec 18:00 and isn’t approved yet — Upgrade firewall (Firewall).",
            "{$patch->reference()} should have started and isn’t approved — Patch the WMS (WMS).",
        ], $bells($otherIt));
        $this->assertSame(["Say how {$switch->reference()} went — Swap the switch finished 9 Dec 20:00. Close it as done or rolled back."], $bells($requester));
        $this->assertSame(['Review who has access to Finance by 15 Dec — Keep, remove or change each account, then complete it.'], $bells($reviewer));
        $this->assertEqualsCanonicalizing([
            'example.com expires 30 Dec 2026 — Domain name. Renew it and record the new expiry date.',
            'Check the WMS database backup ran — Daily to Cloud.',
            'Test a restore from the WMS database backup — Due every 3 months. Record how long it took.',
        ], $bells($owner));
        $this->assertEqualsCanonicalizing([
            'Leak check for AC 1 due by 20 Dec 2026 — Server room: 8.77 tonnes CO2e of R410A.',
            'Follow-up leak check for AC 2 is overdue — Office VRF: 58.46 tonnes CO2e of R410A.',
            'Examination of PS 1 due by 20 Dec 2026 — Compressor, under written scheme W-PS 1.',
            'Repairs to PS 2 due by 15 Dec 2026 — Drain valve seized.',
        ], $bells($plant));

        $this->artisan('reminders:send')->expectsOutput('Sent 0 reminders.')->assertSuccessful();
    }
}
