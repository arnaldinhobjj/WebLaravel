<?php

namespace Database\Seeders;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Enums\WidgetScope;
use App\Models\AccessCredential;
use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\Announcement;
use App\Models\AsbestosItem;
use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\BackupJob;
use App\Models\Budget;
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
use App\Models\ContinuityExercise;
use App\Models\ContinuityPlan;
use App\Models\Contract;
use App\Models\ContractorVisit;
use App\Models\CorrectiveAction;
use App\Models\CourierBooking;
use App\Models\CustomerReturn;
use App\Models\Dashboard;
use App\Models\DataBreach;
use App\Models\DataRequest;
use App\Models\Defibrillator;
use App\Models\DeliveryDiscrepancy;
use App\Models\Department;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\DrivingLicenceCheck;
use App\Models\DseAssessment;
use App\Models\EmergencyContact;
use App\Models\EmergencyLight;
use App\Models\Equipment;
use App\Models\EquipmentCalibration;
use App\Models\EvacuationPlan;
use App\Models\EvCharger;
use App\Models\ExpenseClaim;
use App\Models\FgasUnit;
use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FireDoor;
use App\Models\FireDrill;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\FirstAidKit;
use App\Models\FirstAidTreatment;
use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\Fridge;
use App\Models\FuelFillUp;
use App\Models\Gift;
use App\Models\GrittingArea;
use App\Models\GrittingRun;
use App\Models\HandoverNote;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\InsurancePolicy;
use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\Invoice;
use App\Models\ItRenewal;
use App\Models\KbArticle;
use App\Models\Ladder;
use App\Models\LeaverChecklist;
use App\Models\LeaveRequest;
use App\Models\LeaverTask;
use App\Models\LegalEvaluation;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\LoadingDock;
use App\Models\Locker;
use App\Models\LockerBank;
use App\Models\LockupCheck;
use App\Models\LockupPoint;
use App\Models\LoneWorkSession;
use App\Models\LostItem;
use App\Models\MaintenanceTask;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\Meter;
use App\Models\MileageJourney;
use App\Models\OnboardingChecklist;
use App\Models\OnboardingTask;
use App\Models\OnCallWeek;
use App\Models\OneToOne;
use App\Models\OvertimeClaim;
use App\Models\PackagingMovement;
use App\Models\PackagingType;
use App\Models\Parcel;
use App\Models\ParkingPermit;
use App\Models\PatAppliance;
use App\Models\Patrol;
use App\Models\PatrolRoute;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Models\PettyCashTin;
use App\Models\PolicyDocument;
use App\Models\PpeIssue;
use App\Models\PressureSystem;
use App\Models\Probation;
use App\Models\PulseAnswer;
use App\Models\PulseSubmission;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\RackingRun;
use App\Models\RetentionDisposal;
use App\Models\RetentionRule;
use App\Models\RightToWorkCheck;
use App\Models\Risk;
use App\Models\RollCall;
use App\Models\Room;
use App\Models\SafetyRole;
use App\Models\SafetyStation;
use App\Models\SaltDelivery;
use App\Models\ServiceOutage;
use App\Models\ServiceOutageUpdate;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\Shipment;
use App\Models\SiteInduction;
use App\Models\SiteKey;
use App\Models\Skill;
use App\Models\SoftwareSubscription;
use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\Stocktake;
use App\Models\Substance;
use App\Models\Suggestion;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\SupplierRating;
use App\Models\SupplierReturn;
use App\Models\SupplyRequest;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Thanks;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Models\ToolboxTalk;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
use App\Models\Visitor;
use App\Models\Warehouse;
use App\Models\WasteCollection;
use App\Models\WaterOutlet;
use App\Models\Whereabouts;
use App\Models\WhistleblowingMessage;
use App\Models\WhistleblowingReport;
use App\Models\WorkOrder;
use App\Models\WorkPermit;
use App\Models\YardTrailer;
use App\Services\Workflows\Workflow;
use App\Services\Workflows\WorkflowParser;
use App\Support\PagePermissions;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const URGENT_ACTION = <<<'YAML'
        name: My urgent tickets
        description: Urgent tickets assigned to me
        on:
          run:
            show_on_home: true
        steps:
          - uses: page/open
            with:
              url: /ticket?assignee=me&priority=urgent
        YAML;

    private const CAMERA_ACTION = <<<'YAML'
        name: Report a camera fault
        description: Start a CCTV ticket with the usual questions
        on:
          run:
            show_on_home: true
            inputs:
              camera:
                description: Camera number
                required: true
        steps:
          - uses: ticket/open-form
            with:
              subject: "Camera ${{ inputs.camera }} fault"
              category: cctv
              priority: high
              description: |
                Camera number: ${{ inputs.camera }}
                Location:
                When did it stop working?
        YAML;

    private const WAITING_ACTION = <<<'YAML'
        name: Waiting on others
        description: Tickets waiting on someone else
        on:
          run:
            show_on_home: true
        steps:
          - uses: page/open
            with:
              url: /ticket?status=waiting
        YAML;

    public function run(): void
    {
        $people = collect([
            ['Alex Morgan', 'Operations lead'],
            ['Derek Lamar', 'Quality manager'],
            ['Priya Natarajan', 'Dispatch coordinator'],
            ['Tom Achebe', 'Security officer'],
            ['Helena Brandt', 'Radiation protection'],
            ['Sam Okafor', 'IT support'],
        ])->mapWithKeys(fn ($person) => [
            $person[0] => User::factory()->create([
                'name' => $person[0],
                'username' => str($person[0])->lower()->replace(' ', '.')->toString(),
                'email' => str($person[0])->lower()->replace(' ', '.').'@fortvale.test',
                'job_title' => $person[1],
            ]),
        ]);

        $this->seedAccess($people);
        $this->seedDashboards($people);
        $this->seedMaterials();
        $this->seedVisitors($people);
        $this->seedShifts($people);
        $this->seedTraining($people);
        $this->seedTeams($people);
        $this->seedBuildings($people);
        $this->seedIncidents($people);
        $this->seedMaintenance($people);
        $this->seedWorkOrders($people);
        $this->seedPatrols($people);
        $this->seedAccessCredentials($people);
        $this->seedMeters($people);
        $this->seedSuppliers();
        $this->seedPurchaseOrders($people);
        $this->seedShipments($people);
        $this->seedInvoicesAndBudgets($people);
        $this->seedStock($people);
        $this->seedContracts($people);
        $this->seedEquipment($people);
        $this->seedLeave($people);
        $this->seedRooms($people);
        $this->seedAnnouncements($people);
        $this->seedRisks($people);
        $this->seedLostProperty($people);
        $this->seedKeys($people);
        $this->seedPermits($people);
        $this->seedCorrectiveActions($people);
        $this->seedParking($people);
        $this->seedStocktake($people);
        $this->seedFleet($people);
        $this->seedFireSafety($people);
        $this->seedInspections($people);
        $this->seedWaste($people);
        $this->seedPpe($people);
        $this->seedPolicies($people);
        $this->seedOvertime($people);
        $this->seedExpenses($people);
        $this->seedParcels($people);
        $this->seedSubstances($people);
        $this->seedFirstAid($people);
        $this->seedLockers($people);
        $this->seedVehicleChecks($people);
        $this->seedCleaning($people);
        $this->seedHandover($people);
        $this->seedSuggestions($people);
        $this->seedPettyCash($people);
        $this->seedWaterHygiene($people);
        $this->seedInductions($people);
        $this->seedOnboarding($people);
        $this->seedCalibrations($people);
        $this->seedLoneWorking($people);
        $this->seedOnCall($people);
        $this->seedThanks($people);
        $this->seedEmergencyContacts($people);
        $this->seedDesks($people);
        $this->seedFuel($people);
        $this->seedSupplyRequests($people);
        $this->seedPestControl($people);
        $this->seedMeetings($people);
        $this->seedToolboxTalks($people);
        $this->seedDocks($people);
        $this->seedPat($people);
        $this->seedDseAssessments($people);
        $this->seedWhereabouts($people);
        $this->seedPoolVehicleBookings($people);
        $this->seedReturnToWork($people);
        $this->seedAsbestos($people);
        $this->seedFridges($people);
        $this->seedGritting($people);
        $this->seedPulse($people);
        $this->seedLiftingEquipment($people);
        $this->seedAfterHours($people);
        $this->seedEmergencyLighting($people);
        $this->seedFireDoors($people);
        $this->seedLadders($people);
        $this->seedDefibrillators($people);
        $this->seedSafetyStations($people);
        $this->seedLeavers($people);
        $this->seedFireRiskAssessments($people);
        $this->seedBuildingCertificates($people);
        $this->seedRacking($people);
        $this->seedForklifts($people);
        $this->seedLev($people);
        $this->seedEvacuationPlans($people);
        $this->seedSafetyRoles($people);
        $this->seedStartDatesAndManagers($people);
        $this->seedRightToWork($people);
        $this->seedDrivingLicences($people);
        $this->seedProbations($people);
        $this->seedOneToOnes($people);
        $this->seedHealthSurveillance($people);
        $this->seedTrainingRequests($people);
        $this->seedExitInterviews($people);
        $this->seedTimesheets($people);
        $this->seedShiftSwaps($people);
        $this->seedSicknessHistory($people);
        $this->seedEvents($people);
        $this->seedKnowledgeBase($people);
        $this->seedSkills($people);
        $this->seedLockups($people);
        $this->seedAlarmActivations($people);
        $this->seedCctvRequests($people);
        $this->seedContractorVisits($people);
        $this->seedRollCalls($people);
        $this->seedEvCharging($people);
        $this->seedPenaltyCharges($people);
        $this->seedDiscrepancies($people);
        $this->seedSupplierReturns($people);
        $this->seedPackaging($people);
        $this->seedCouriers($people);
        $this->seedYard($people);
        $this->seedStockBatches($people);
        $this->seedCustomerReturns($people);
        $this->seedPurchaseRequests($people);
        $this->seedCompanyCards($people);
        $this->seedSubscriptions($people);
        $this->seedInsurance($people);
        $this->seedGifts($people);
        $this->seedInterests($people);
        $this->seedDataRequests($people);
        $this->seedDataBreaches($people);
        $this->seedRetention($people);
        $this->seedWhistleblowing($people);
        $this->seedComplaints($people);
        $this->seedAudits($people);
        $this->seedLegalRegister($people);
        $this->seedContinuity($people);
        $this->seedChanges($people);
        $this->seedAccessReviews($people);
        $this->seedRenewals($people);
        $this->seedBackups($people);
        $this->seedOutages($people);
        $this->seedFgas($people);
        $this->seedPressureSystems($people);

        // This morning's reminders for contract notice dates and warranties.
        Artisan::call('reminders:send');

        $compliance = Tag::create(['name' => 'Compliance', 'description' => 'Reads the compliance report and every incident.', 'permissions' => ['reports.compliance', 'incidents.view', 'incidents.view_all', 'training.view', 'interests.manage', 'data_requests.view', 'data_requests.create', 'data_requests.edit', 'breaches.view', 'breaches.create', 'breaches.manage', 'retention.view', 'retention.create', 'retention.edit', 'whistleblowing.view', 'whistleblowing.create', 'whistleblowing.manage', 'complaints.view', 'complaints.create', 'complaints.edit', 'audits.view', 'audits.create', 'audits.edit', 'legal.view', 'legal.create', 'legal.edit', 'continuity.view', 'continuity.create', 'continuity.edit', 'fgas.view', 'reports.carbon']]);
        $people['Derek Lamar']->tags()->syncWithoutDetaching([$compliance->id]);

        $parser = app(WorkflowParser::class);
        foreach ([self::URGENT_ACTION, self::CAMERA_ACTION, self::WAITING_ACTION] as $yaml) {
            $people['Alex Morgan']->actions()->make()
                ->fillFromWorkflow($parser->parse($yaml, Workflow::PERSONAL, 'personal:new'))
                ->save();
        }

        // [id, subject, category, priority, status, requester, assignee, days ago, description, comments]
        $tickets = [
            [37941, 'Confirm review of building C inspection checklist', 'quality', 'high', 'open', 'Derek Lamar', 'Alex Morgan', 2,
                "The inspection checklist for building C was updated after last month's findings. Every team lead needs to confirm they have reviewed it before Friday's audit.",
                [['Derek Lamar', 'Could you please confirm you have reviewed the updated inspection checklist for building C before Friday’s audit? We need sign-off from every team lead.']]],
            [37902, 'Overlapping crews on Tuesday dispatch schedule', 'dispatch', 'normal', 'in_progress', 'Priya Natarajan', 'Alex Morgan', 3,
                'The dispatch schedule for next week has crews B and D both booked on the Tuesday 06:00 departure.',
                [['Priya Natarajan', 'The dispatch schedule for next week has two overlapping crews on Tuesday. Can you take a look and pick one?']]],
            [37855, 'Camera 14 at north gate offline', 'cctv', 'urgent', 'waiting', 'Tom Achebe', 'Sam Okafor', 1,
                'Camera 14 (north gate) stopped streaming at 05:40. Facilities believes the switch in cabinet N2 has failed.',
                [['Sam Okafor', 'Switch in N2 is not responding. A contractor call-out needs approval.'], ['Tom Achebe', 'Camera 14 at the north gate has been offline since this morning. Facilities says it is a network issue — can you approve the call-out?']]],
            [37810, 'Question about March dosimetry readings', 'nuclear', 'normal', 'open', 'Helena Brandt', 'Alex Morgan', 6,
                'Follow-up on the Q1 dosimetry report: two badges in unit 2 show readings above the monthly average.',
                [['Helena Brandt', 'Thanks for the quick turnaround on the dosimetry report. One last question about the March readings, see the attached note.']]],
            [37796, 'Printer on floor 2 jams on double-sided jobs', 'it', 'normal', 'open', 'Alex Morgan', null, 1,
                'The HP printer next to meeting room 2B jams every time a double-sided job is sent. Single-sided works fine.', []],
            [37770, 'First aid kit restock in workshop', 'health', 'low', 'resolved', 'Tom Achebe', 'Helena Brandt', 9,
                'The workshop first aid kit is missing burn dressings and eye wash.',
                [['Helena Brandt', 'Restocked this morning and added a checklist to the lid.']]],
            [37731, 'Badge reader at loading dock rejects valid cards', 'facilities', 'high', 'in_progress', 'Priya Natarajan', 'Sam Okafor', 4,
                'Drivers with valid badges are being refused at the loading dock reader since the firmware update.', []],
            [37702, 'Request access to Quality audit folder', 'it', 'low', 'closed', 'Derek Lamar', 'Sam Okafor', 14,
                'New auditor needs read access to the Quality audit folder.', [['Sam Okafor', 'Access granted.']]],
        ];

        foreach ($tickets as [$id, $subject, $category, $priority, $status, $requester, $assignee, $daysAgo, $description, $comments]) {
            $created = Carbon::now()->subDays($daysAgo)->setTime(9, 15);

            $ticket = new Ticket([
                'subject' => $subject,
                'description' => $description,
                'category' => $category,
                'priority' => $priority,
                'status' => $status,
                'requester_id' => $people[$requester]->id,
                'assignee_id' => $assignee ? $people[$assignee]->id : null,
            ]);
            $ticket->id = $id;
            $ticket->created_at = $created;
            $ticket->resolved_at = in_array($status, ['resolved', 'closed']) ? $created->copy()->addDay() : null;
            $ticket->save();

            $at = $created->copy();
            $ticket->activities()->forceCreate(['type' => 'created', 'user_id' => $people[$requester]->id, 'created_at' => $at]);
            if ($assignee) {
                $ticket->activities()->forceCreate(['type' => 'assignee', 'user_id' => $people[$requester]->id, 'to_label' => $assignee, 'created_at' => $at->addMinutes(20)]);
            }
            foreach ($comments as [$author, $body]) {
                $ticket->activities()->forceCreate(['type' => 'comment', 'user_id' => $people[$author]->id, 'body' => $body, 'created_at' => $at->addHours(3)]);
            }
            if ($status !== 'open') {
                $ticket->activities()->forceCreate(['type' => 'status', 'user_id' => $people[$assignee ?? $requester]->id, 'from_label' => 'Open', 'to_label' => $ticket->status->label(), 'created_at' => $at->addHour()]);
            }

            $ticket->updated_at = $at;
            $ticket->saveQuietly();
        }
    }

    /**
     * A shared team dashboard and Alex's own, which opens at /dashboard for Alex.
     *
     * @param  Collection<string, User>  $people
     */
    private function seedDashboards($people): void
    {
        $alex = $people['Alex Morgan'];

        $team = new Dashboard(['name' => 'Team overview', 'visibility' => DashboardVisibility::Shared]);
        $team->user_id = $alex->id;
        $team->save();
        $team->addRecommendedWidgets();
        $team->addWidget(DashboardWidgetType::TicketsByCategory, WidgetScope::Everyone);
        $urgent = $team->addWidget(DashboardWidgetType::Table, WidgetScope::Everyone, 2, [
            'source' => 'tickets',
            'columns' => ['number', 'subject', 'assignee', 'updated'],
            'filters' => ['status' => 'active', 'priority' => 'urgent', 'sort' => 'oldest'],
            'limit' => 5,
        ]);
        $urgent->update(['title' => 'Urgent and still open']);

        $mine = new Dashboard(['name' => 'My work', 'visibility' => DashboardVisibility::Personal]);
        $mine->user_id = $alex->id;
        $mine->save();
        $mine->addRecommendedWidgets();
        $mine->addWidget(DashboardWidgetType::Table, WidgetScope::Everyone, null, [
            'source' => 'purchase_orders', 'columns' => ['number', 'title', 'requester', 'total'], 'filters' => ['tab' => 'approve'], 'limit' => 5,
        ])->update(['title' => 'Orders to approve']);
        $mine->addWidget(DashboardWidgetType::Table, WidgetScope::Everyone, null, [
            'source' => 'stock', 'columns' => ['name', 'on_hand', 'min_level'], 'filters' => ['level' => 'low'], 'limit' => 5,
        ])->update(['title' => 'Low stock']);
        $mine->addWidget(DashboardWidgetType::ExpiringSoon);

        $alex->forceFill(['default_dashboard_id' => $mine->id])->save();
    }

    /**
     * Departments, tags and who gets what. Seeded people sign in with the password "password".
     *
     * @param  Collection<string, User>  $people
     */
    private function seedAccess($people): void
    {
        $administrator = Tag::firstOrCreate(['name' => 'Administrator'], [
            'description' => 'Every permission.',
            'permissions' => array_keys(PagePermissions::all()),
        ]);
        $helpdesk = Tag::create(['name' => 'Helpdesk', 'description' => 'Picks up, changes and assigns every ticket.', 'permissions' => ['tickets.view', 'tickets.view_all', 'tickets.edit', 'tickets.assign', 'complaints.view', 'complaints.create', 'changes.view', 'changes.create', 'changes.manage', 'access_reviews.view', 'access_reviews.create', 'access_reviews.edit', 'renewals.view', 'renewals.create', 'renewals.edit', 'backups.view', 'backups.create', 'backups.edit', 'outages.view', 'outages.create', 'outages.manage']]);
        $reception = Tag::create(['name' => 'Reception', 'description' => 'Signs visitors in and out.', 'permissions' => ['visitors.view', 'visitors.create', 'visitors.edit']]);
        $editors = Tag::create(['name' => 'Action editors', 'description' => 'Maintains the shared actions.', 'permissions' => ['shared_actions.view', 'shared_actions.edit']]);

        $departments = [
            'Operations' => [[$editors], ['Alex Morgan', 'Derek Lamar', 'Priya Natarajan']],
            'Facilities' => [[$reception], ['Tom Achebe', 'Helena Brandt']],
            'IT' => [[$helpdesk], ['Sam Okafor']],
        ];

        foreach ($departments as $name => [$tags, $members]) {
            $department = Department::create(['name' => $name]);
            $department->tags()->attach(collect($tags)->pluck('id'));
            foreach ($members as $member) {
                $people[$member]->update(['department_id' => $department->id]);
            }
        }

        $people['Alex Morgan']->tags()->syncWithoutDetaching([$administrator->id]);
    }

    /**
     * A handful of recurring tasks: one overdue, one due today, the rest later.
     */
    /**
     * Teams across departments, with the training each one needs.
     */
    private function seedTeams($people): void
    {
        $teams = [
            ['First aiders', 'Give first aid on site until help arrives.', 'Helena Brandt', ['Alex Morgan', 'Derek Lamar', 'Tom Achebe', 'Sam Okafor'], ['First aid']],
            ['Fire wardens', 'Clear their area when the alarm sounds and report to the assembly point.', 'Tom Achebe', ['Alex Morgan', 'Priya Natarajan'], ['Fire warden', 'Site induction']],
            ['Night crew', 'Covers the site between 22:00 and 06:00.', 'Tom Achebe', ['Sam Okafor'], []],
        ];

        foreach ($teams as [$name, $description, $lead, $members, $courses]) {
            $team = Team::create(['name' => $name, 'description' => $description, 'lead_id' => $people[$lead]->id]);
            $team->members()->attach(collect([$lead, ...$members])->map(fn (string $person): int => $people[$person]->id)->all());
            $team->requiredCourses()->attach(TrainingCourse::whereIn('name', $courses)->pluck('id')->all());
        }
    }

    /**
     * The sites that maintenance and incidents happen in.
     */
    private function seedBuildings($people): void
    {
        $buildings = [
            ['Building C', 'BC', '3 Foundry Lane', 3, 'Alex Morgan'],
            ['Warehouse B', 'WB', '12 Dock Road', 1, 'Priya Natarajan'],
            ['Power house', 'PH', 'East yard', 1, 'Sam Okafor'],
            ['Radiation lab', 'RL', '1 Foundry Lane', 2, 'Helena Brandt'],
            ['Workshop', 'WS', 'North yard', 1, 'Derek Lamar'],
            ['Gatehouse', 'GH', 'North gate', 1, 'Tom Achebe'],
        ];

        foreach ($buildings as [$name, $code, $address, $floors, $contact]) {
            Building::create(['name' => $name, 'code' => $code, 'address' => $address, 'floors' => $floors, 'contact_id' => $people[$contact]->id]);
        }
    }

    /**
     * A few jobs at different stages, one late, one from an incident and one finished.
     */
    private function seedWorkOrders($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');

        $door = WorkOrder::create([
            'title' => 'Replace the door closer on the north entrance', 'building_id' => $building('Building C'), 'location' => 'North entrance',
            'priority' => 'normal', 'status' => 'scheduled', 'assignee_id' => $people['Tom Achebe']->id, 'requested_by_id' => $people['Derek Lamar']->id,
            'due_on' => today()->addDays(2), 'description' => 'The door slams shut and no longer latches.',
        ]);
        foreach (['Order the closer', 'Fit the closer', 'Adjust closing speed'] as $position => $label) {
            $door->items()->create(['label' => $label, 'position' => $position, 'done_at' => $position === 0 ? now()->subDay() : null, 'done_by_id' => $position === 0 ? $people['Tom Achebe']->id : null]);
        }

        $rack = WorkOrder::create([
            'title' => 'Re-anchor the top rack in aisle 4', 'building_id' => $building('Warehouse B'), 'location' => 'Aisle 4', 'priority' => 'urgent',
            'status' => 'in_progress', 'assignee_id' => $people['Alex Morgan']->id, 'requested_by_id' => $people['Priya Natarajan']->id,
            'due_on' => today()->subDay(), 'incident_id' => Incident::where('title', 'like', 'Pallet slipped%')->value('id'),
        ]);
        $rack->items()->create(['label' => 'Unload the top shelf', 'position' => 0]);
        $rack->items()->create(['label' => 'Fit new anchor bolts', 'position' => 1]);
        $rack->notes()->create(['user_id' => $people['Alex Morgan']->id, 'body' => 'Bolts arrive this afternoon. Aisle stays taped off until then.']);

        WorkOrder::create([
            'title' => 'Mount a second monitor at the gatehouse desk', 'building_id' => $building('Gatehouse'), 'priority' => 'low', 'status' => 'open',
            'requested_by_id' => $people['Tom Achebe']->id,
        ]);

        $light = WorkOrder::create([
            'title' => 'Swap the flickering lights in the workshop', 'building_id' => $building('Workshop'), 'priority' => 'normal', 'status' => 'open',
            'assignee_id' => $people['Sam Okafor']->id, 'requested_by_id' => $people['Derek Lamar']->id, 'due_on' => today()->subDays(5),
        ]);
        $light->applyChanges(['status' => 'done'], $people['Sam Okafor']);
    }

    /**
     * Two routes, a Security tag for Tom, and a few patrols: one all clear,
     * one that missed a checkpoint and found a problem.
     */
    private function seedPatrols($people): void
    {
        $security = Tag::create(['name' => 'Security', 'description' => 'Walks patrols and sees who holds which badge or key.', 'permissions' => ['patrols.view', 'patrols.create', 'access.view']]);
        $people['Tom Achebe']->tags()->syncWithoutDetaching([$security->id]);

        $perimeter = PatrolRoute::create(['name' => 'Perimeter round', 'description' => 'Fences, gates and the yards.', 'every_hours' => 4]);
        $perimeter->syncCheckpoints(['North gate', 'Car park', 'Loading bay', 'Warehouse B doors', 'Power house fence', 'East yard']);
        $inside = PatrolRoute::create(['name' => 'Building C inside', 'building_id' => Building::where('name', 'Building C')->value('id'), 'every_hours' => 12]);
        $inside->syncCheckpoints(['Reception', 'Server room door', 'Fire exits floor 1', 'Fire exits floor 2', 'Roof hatch']);

        $walk = function (PatrolRoute $route, Carbon $startedAt, array $skip = [], array $problems = []) use ($people): void {
            $patrol = $route->patrols()->create(['user_id' => $people['Tom Achebe']->id, 'started_at' => $startedAt]);
            foreach ($route->checkpoints as $index => $checkpoint) {
                if (in_array($checkpoint->name, $skip, true)) {
                    continue;
                }
                $patrol->checks()->create([
                    'patrol_checkpoint_id' => $checkpoint->id, 'checkpoint_name' => $checkpoint->name, 'checked_at' => $startedAt->copy()->addMinutes(4 * ($index + 1)),
                    'note' => $problems[$checkpoint->name] ?? null, 'problem' => isset($problems[$checkpoint->name]),
                ]);
            }
            $patrol->finish();
            $patrol->update(['finished_at' => $startedAt->copy()->addMinutes(30)]);
        };

        $walk($perimeter, now()->subDay()->setTime(2, 0), ['East yard'], ['Car park' => 'Barrier left up and the light by bay 3 is out.']);
        $walk($inside, now()->subDay()->setTime(21, 0));
        $walk($perimeter, now()->subHours(2)->startOfHour());

        Patrol::create(['patrol_route_id' => $inside->id, 'user_id' => $people['Tom Achebe']->id, 'started_at' => now()->subMinutes(10)]);
    }

    /**
     * Badges for everyone, a few keys, one running out, one expired and not
     * returned, and one lost.
     */
    private function seedAccessCredentials($people): void
    {
        $building = fn (string ...$names): array => Building::whereIn('name', $names)->pluck('id')->all();
        $issuer = $people['Alex Morgan']->id;
        $number = 1040;

        foreach ($people as $person) {
            AccessCredential::create(['user_id' => $person->id, 'kind' => 'badge', 'number' => 'B-'.$number++, 'all_buildings' => true, 'issued_on' => today()->subMonths(14), 'issued_by_id' => $issuer]);
        }

        $keys = [
            ['Tom Achebe', 'key', 'K-07', ['Gatehouse', 'Power house'], -400, null, null, null],
            ['Sam Okafor', 'fob', 'F-221', ['Building C'], -90, 20, null, 'Server room'],
            ['Helena Brandt', 'key', 'K-12', ['Radiation lab'], -700, null, null, null],
            ['Priya Natarajan', 'badge', 'B-9001', ['Warehouse B'], -60, -3, null, 'Temporary while her badge was replaced'],
            ['Derek Lamar', 'key', 'K-03', ['Workshop'], -300, null, -20, null],
        ];

        foreach ($keys as [$person, $kind, $code, $buildings, $issuedAgo, $expiresIn, $lostAgo, $note]) {
            $credential = AccessCredential::create([
                'user_id' => $people[$person]->id, 'kind' => $kind, 'number' => $code, 'issued_on' => today()->addDays($issuedAgo),
                'expires_on' => $expiresIn === null ? null : today()->addDays($expiresIn), 'lost_on' => $lostAgo === null ? null : today()->addDays($lostAgo),
                'issued_by_id' => $issuer, 'note' => $note,
            ]);
            $credential->buildings()->attach($building(...$buildings));
        }
    }

    /**
     * Meters with monthly readings over a year; the warehouse water meter
     * jumps in the last month (a leak) and the gas meter is overdue.
     */
    private function seedMeters($people): void
    {
        $meters = [
            ['Building C main supply', 'electricity', 'kWh', 'Building C', 'E-44812', 30, 15000, 410],
            ['Warehouse B water', 'water', 'm³', 'Warehouse B', 'W-2291', 30, 820, 2.1],
            ['Power house gas', 'gas', 'm³', 'Power house', null, 30, 5400, 38],
            ['Radiation lab electricity', 'electricity', 'kWh', 'Radiation lab', 'E-50017', 30, 7200, 260],
        ];

        foreach ($meters as [$name, $utility, $unit, $building, $serial, $every, $start, $perDay]) {
            $meter = Meter::create([
                'name' => $name, 'utility' => $utility, 'unit' => $unit, 'serial' => $serial, 'read_every_days' => $every,
                'building_id' => Building::where('name', $building)->value('id'),
            ]);

            $value = $start;
            $lastDay = $utility === 'gas' ? 45 : 2;
            for ($month = 11; $month >= 0; $month--) {
                $readOn = today()->subDays($lastDay + $month * 30);
                $leak = $utility === 'water' && $month === 0;
                $value += $perDay * 30 * ($leak ? 2.4 : (0.9 + (($month * 7) % 5) / 20));
                $meter->readings()->create([
                    'read_on' => $readOn, 'value' => round($value, 2), 'user_id' => $people['Sam Okafor']->id,
                    'note' => $leak ? 'Ground wet by the north wall' : null,
                ]);
            }
        }
    }

    /**
     * Suppliers in each category; one on hold and one blocked.
     */
    private function seedSuppliers(): void
    {
        $suppliers = [
            ['Nordic Fixings', 'parts', 'approved', 'Ingrid Dahl', 'orders@nordicfixings.test', '+44 20 7946 0101', 'FV-1182'],
            ['SafeGuard Supplies', 'safety', 'approved', 'Marcus Reid', 'sales@safeguard.test', '+44 20 7946 0144', 'SG-55120'],
            ['Brightline IT', 'it', 'approved', 'Chen Wei', 'accounts@brightline.test', '+44 20 7946 0199', 'BL-3307'],
            ['CleanCo Facilities', 'facilities', 'approved', null, 'hello@cleanco.test', null, null],
            ['Apex Lifts', 'services', 'on_hold', 'Rosa Ortiz', null, '+44 20 7946 0222', 'AX-901'],
            ['Cheapo Electrical', 'parts', 'blocked', null, null, null, null],
        ];

        foreach ($suppliers as [$name, $category, $status, $contact, $email, $phone, $account]) {
            Supplier::create([
                'name' => $name, 'category' => $category, 'status' => $status, 'contact_name' => $contact,
                'email' => $email, 'phone' => $phone, 'account_number' => $account,
                'notes' => match ($status) {
                    'on_hold' => 'On hold until the lift service contract is renewed in January.',
                    'blocked' => 'Blocked after the faulty RCD batch in 2025. Do not order.',
                    default => null,
                },
            ]);
        }

        // [supplier, kind, reference, runs out in days]: one expired, two running out.
        $certificates = [
            ['Nordic Fixings', 'public_liability', 'PL-448812', 210], ['Nordic Fixings', 'iso_9001', 'Q-20931', 18],
            ['SafeGuard Supplies', 'public_liability', 'PL-100277', 300], ['SafeGuard Supplies', 'iso_45001', 'OHS-5512', 400],
            ['Brightline IT', 'iso_27001', 'IS-77810', -9], ['Brightline IT', 'public_liability', 'PL-330019', 25],
            ['CleanCo Facilities', 'employers_liability', 'EL-90021', 150], ['CleanCo Facilities', 'public_liability', 'PL-71203', 120],
        ];
        foreach ($certificates as [$supplier, $type, $reference, $days]) {
            SupplierCertificate::create(['supplier_id' => Supplier::where('name', $supplier)->value('id'), 'type' => $type, 'reference' => $reference, 'expires_on' => today()->addDays($days)]);
        }
    }

    /**
     * A Purchasing tag for Priya and orders at each stage: one waiting for
     * approval, one approved for a work order, a draft, a rejected one and one received.
     */
    private function seedPurchaseOrders($people): void
    {
        $purchasing = Tag::create(['name' => 'Purchasing', 'description' => 'Approves purchase orders and keeps the supplier list.', 'permissions' => ['purchase_orders.view', 'purchase_orders.create', 'purchase_orders.approve', 'suppliers.create', 'suppliers.edit', 'invoices.view', 'invoices.create', 'invoices.edit', 'budgets.view', 'stock.create', 'stock.edit', 'stock.adjust', 'contracts.view', 'contracts.create', 'contracts.edit', 'equipment.edit', 'equipment.lend', 'suppliers.rate', 'discrepancies.view', 'discrepancies.create', 'discrepancies.edit', 'supplier_returns.view', 'supplier_returns.create', 'supplier_returns.edit', 'packaging.view', 'packaging.create', 'packaging.edit', 'customer_returns.view', 'customer_returns.create', 'customer_returns.edit', 'purchase_requests.manage', 'card_transactions.manage', 'gifts.manage', 'subscriptions.view', 'subscriptions.create', 'subscriptions.edit', 'insurance.view', 'insurance.create', 'insurance.edit']]);
        $people['Priya Natarajan']->tags()->syncWithoutDetaching([$purchasing->id]);
        $supplier = fn (string $name): int => Supplier::where('name', $name)->value('id');

        // [title, supplier, requester, needed in days, lines, moves [move, by, note], work order title]
        $orders = [
            ['Replacement radio batteries', 'SafeGuard Supplies', 'Tom Achebe', 7, [['Two-way radio battery, 2500 mAh', 12, 1850], ['Multi-bay charger', 1, 12900]], [['submit', 'Tom Achebe', null]], null],
            ['Anchor bolts for aisle 4', 'Nordic Fixings', 'Alex Morgan', 2, [['M12 wedge anchor, box of 50', 2, 4475], ['Rack upright base plate', 4, 2299]], [['submit', 'Alex Morgan', null], ['approve', 'Priya Natarajan', 'Fine, urgent because of the incident.']], 'Re-anchor the top rack in aisle 4'],
            ['Second monitor for the gatehouse', 'Brightline IT', 'Alex Morgan', null, [['24" monitor', 1, 16900], ['Monitor arm', 1, 4500]], [], 'Mount a second monitor at the gatehouse desk'],
            ['Docking stations for the IT bench', 'Brightline IT', 'Sam Okafor', null, [['USB-C docking station', 6, 21900]], [['submit', 'Sam Okafor', null], ['reject', 'Priya Natarajan', 'Six is more than we need. Two for the bench, and get a quote for the rest.']], null],
            ['Cleaning supplies for Q4', 'CleanCo Facilities', 'Helena Brandt', null, [['Floor cleaner, 5 l', 8, 1299], ['Microfibre cloths, pack of 20', 5, 899]], [['submit', 'Helena Brandt', null], ['approve', 'Alex Morgan', null], ['receive', 'Helena Brandt', null]], null],
        ];

        foreach ($orders as [$title, $from, $requester, $neededIn, $lines, $moves, $workOrder]) {
            $order = PurchaseOrder::create([
                'title' => $title, 'supplier_id' => $supplier($from), 'requested_by_id' => $people[$requester]->id, 'status' => 'draft',
                'needed_by' => $neededIn === null ? null : today()->addDays($neededIn),
                'work_order_id' => $workOrder === null ? null : WorkOrder::where('title', $workOrder)->value('id'),
            ]);
            $order->replaceLines(array_map(fn (array $line): array => ['description' => $line[0], 'stock_item_id' => null, 'quantity' => $line[1], 'unit_price_cents' => $line[2]], $lines));
            $order->notes()->create(['user_id' => $people[$requester]->id, 'change' => 'created it']);
            foreach ($moves as [$move, $by, $note]) {
                $order->move($move, $people[$by], $note);
            }
        }

        // Scorecards: [supplier, by, quality, delivery, price, comment, days ago, order title]
        $ratings = [
            ['CleanCo Facilities', 'Helena Brandt', 5, 4, 4, 'All there, one box a day late.', 6, 'Cleaning supplies for Q4'],
            ['Nordic Fixings', 'Priya Natarajan', 4, 5, 3, 'Next-day delivery as promised.', 70, null],
            ['Nordic Fixings', 'Alex Morgan', 5, 4, 3, null, 30, null],
            ['Brightline IT', 'Sam Okafor', 3, 2, 4, 'Toner keeps arriving late.', 20, null],
            ['Cheapo Electrical', 'Priya Natarajan', 1, 3, 5, 'Faulty RCD batch. Cheap, but not worth it.', 400, null],
        ];
        foreach ($ratings as [$name, $by, $quality, $delivery, $price, $comment, $daysAgo, $orderTitle]) {
            SupplierRating::create([
                'supplier_id' => $supplier($name), 'user_id' => $people[$by]->id, 'quality' => $quality, 'delivery' => $delivery, 'price' => $price, 'comment' => $comment,
                'purchase_order_id' => $orderTitle === null ? null : PurchaseOrder::where('title', $orderTitle)->value('id'),
                'created_at' => now()->subDays($daysAgo),
            ]);
        }
    }

    /**
     * Reception logs and receives shipments: the bolts for the approved order
     * arrive today, a toner delivery is late, a pump goes out for repair, and
     * the cleaning supplies came last week.
     */
    private function seedShipments($people): void
    {
        Tag::where('name', 'Reception')->first()?->update(['permissions' => ['visitors.view', 'visitors.create', 'visitors.edit', 'shipments.view', 'shipments.create', 'shipments.edit', 'couriers.view', 'couriers.create', 'couriers.edit', 'yard.view', 'yard.create', 'yard.edit']]);
        $order = fn (string $title): ?PurchaseOrder => PurchaseOrder::where('title', $title)->first();
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');

        $bolts = $order('Anchor bolts for aisle 4');
        Shipment::create([
            'direction' => 'inbound', 'title' => "PO #{$bolts->id} {$bolts->title}", 'status' => 'in_transit', 'supplier_id' => $bolts->supplier_id,
            'purchase_order_id' => $bolts->id, 'building_id' => $building('Warehouse B'), 'carrier' => 'DHL', 'tracking_number' => '4927351802',
            'packages' => 1, 'expected_on' => today(), 'created_by_id' => $people['Alex Morgan']->id,
        ]);
        Shipment::create([
            'direction' => 'inbound', 'title' => 'Printer toner', 'status' => 'booked', 'supplier_id' => Supplier::where('name', 'Brightline IT')->value('id'),
            'carrier' => 'DPD', 'tracking_number' => '15501234567890', 'expected_on' => today()->subDays(2), 'building_id' => $building('Building C'),
            'created_by_id' => $people['Sam Okafor']->id,
        ]);
        Shipment::create([
            'direction' => 'outbound', 'title' => 'Faulty pump for repair', 'status' => 'booked', 'counterparty' => 'Hydro Repairs Ltd',
            'carrier' => 'UPS', 'packages' => 1, 'expected_on' => today()->addDay(), 'building_id' => $building('Power house'),
            'notes' => 'Collection from the power house loading bay. Needs the pallet truck.', 'created_by_id' => $people['Helena Brandt']->id,
        ]);
        $cleaning = $order('Cleaning supplies for Q4');
        Shipment::create([
            'direction' => 'inbound', 'title' => "PO #{$cleaning->id} {$cleaning->title}", 'status' => 'arrived', 'supplier_id' => $cleaning->supplier_id,
            'purchase_order_id' => $cleaning->id, 'packages' => 3, 'expected_on' => today()->subDays(6), 'arrived_at' => today()->subDays(6)->setTime(10, 15),
            'handled_by_id' => $people['Helena Brandt']->id, 'created_by_id' => $people['Helena Brandt']->id,
        ]);
    }

    /**
     * This year's budgets (Facilities is nearly spent, so Tom's radio order
     * would go over) and invoices: one paid, one that doesn't match its
     * order, and one overdue without an order.
     */
    private function seedInvoicesAndBudgets($people): void
    {
        foreach (['Operations' => 25000_00, 'Facilities' => 400_00, 'IT' => 1500_00] as $department => $cents) {
            Budget::create(['department_id' => Department::where('name', $department)->value('id'), 'year' => (int) today()->format('Y'), 'amount_cents' => $cents]);
        }

        $order = fn (string $title): PurchaseOrder => PurchaseOrder::where('title', $title)->firstOrFail();
        $cleaning = $order('Cleaning supplies for Q4');
        Invoice::create([
            'supplier_id' => $cleaning->supplier_id, 'purchase_order_id' => $cleaning->id, 'number' => 'CC-20931', 'issued_on' => today()->subDays(20),
            'due_on' => today()->addDays(10), 'amount_cents' => $cleaning->total_cents, 'status' => 'paid', 'logged_by_id' => $people['Priya Natarajan']->id,
            'approved_by_id' => $people['Alex Morgan']->id, 'approved_at' => now()->subDays(15), 'paid_on' => today()->subDays(12), 'payment_reference' => 'BACS 88213',
        ]);
        $bolts = $order('Anchor bolts for aisle 4');
        Invoice::create([
            'supplier_id' => $bolts->supplier_id, 'purchase_order_id' => $bolts->id, 'number' => 'NF-7741', 'issued_on' => today()->subDay(),
            'due_on' => today()->addDays(29), 'amount_cents' => $bolts->total_cents + 12_50, 'logged_by_id' => $people['Priya Natarajan']->id,
            'notes' => 'Includes a delivery charge that was not on the order.',
        ]);
        Invoice::create([
            'supplier_id' => Supplier::where('name', 'Brightline IT')->value('id'), 'number' => 'BL-INV-5520', 'issued_on' => today()->subDays(40),
            'due_on' => today()->subDays(10), 'amount_cents' => 89_00, 'status' => 'approved', 'logged_by_id' => $people['Priya Natarajan']->id,
            'approved_by_id' => $people['Alex Morgan']->id, 'approved_at' => now()->subDays(30), 'notes' => 'Printer toner, ordered by phone.',
        ]);
    }

    /**
     * Two warehouses and a van, a few items with history, and cable ties
     * below their minimum so the low-stock tab and reorder have something.
     */
    private function seedStock($people): void
    {
        $main = Warehouse::create(['name' => 'Main store', 'code' => 'MAIN', 'location' => 'Warehouse B, ground floor']);
        $plant = Warehouse::create(['name' => 'Plant room store', 'code' => 'PLANT', 'location' => 'Building C, basement']);
        Warehouse::create(['name' => 'Maintenance van', 'code' => 'VAN1']);

        $supplier = fn (string $name): ?int => Supplier::where('name', $name)->value('id');
        $doorCloser = WorkOrder::where('title', 'Replace the door closer on the north entrance')->firstOrFail();
        $items = [
            ['BOLT-M12', 'M12 anchor bolt', 'each', 100, 200, 'Nordic Fixings', 45, [[$main, 160]]],
            ['TIE-300', 'Cable ties, 300 mm', 'pack', 10, 20, 'Nordic Fixings', 350, [[$main, 3], [$plant, 1]]],
            ['GLOVE-L', 'Nitrile gloves, large', 'box', 6, 12, 'SafeGuard Supplies', 899, [[$main, 9]]],
            ['FILTER-F7', 'Air handling filter F7', 'each', 4, 8, null, null, [[$plant, 6]]],
            ['TONER-HP', 'Printer toner', 'each', 0, 0, 'Brightline IT', 7900, []],
        ];

        foreach ($items as [$sku, $name, $unit, $min, $reorder, $from, $price, $levels]) {
            $item = StockItem::create([
                'sku' => $sku, 'name' => $name, 'unit' => $unit, 'min_level' => $min, 'reorder_quantity' => $reorder,
                'supplier_id' => $from === null ? null : $supplier($from), 'unit_price_cents' => $price,
            ]);
            foreach ($levels as [$warehouse, $quantity]) {
                $item->record('in', $warehouse->id, $quantity + 5, null, 'Opening stock', $people['Priya Natarajan']);
                $item->record('out', $warehouse->id, 5, null, "Work order #{$doorCloser->id}: {$doorCloser->title}", $people['Tom Achebe'], $doorCloser->id);
            }
        }

        // An approved restock of cable ties: the first 5 packs have arrived.
        $ties = StockItem::where('sku', 'TIE-300')->firstOrFail();
        $restock = PurchaseOrder::create(['title' => 'Restock: Cable ties, 300 mm', 'supplier_id' => $ties->supplier_id, 'requested_by_id' => $people['Priya Natarajan']->id, 'status' => 'draft', 'needed_by' => today()->addDays(5)]);
        $restock->replaceLines([['description' => 'Cable ties, 300 mm (TIE-300)', 'stock_item_id' => $ties->id, 'quantity' => 20, 'unit_price_cents' => 350]]);
        $restock->notes()->create(['user_id' => $people['Priya Natarajan']->id, 'change' => 'created it']);
        $restock->move('submit', $people['Priya Natarajan']);
        $restock->move('approve', $people['Alex Morgan']);
        $restock->receiveGoods([$restock->lines()->value('id') => 5], $main, $people['Helena Brandt']);
    }

    /**
     * Contracts: lift maintenance to decide on within days, one that renewed
     * by itself, a fixed-term one and one that has ended.
     */
    private function seedContracts($people): void
    {
        $supplier = fn (string $name): int => Supplier::where('name', $name)->value('id');
        $priya = $people['Priya Natarajan']->id;

        Contract::create([
            'supplier_id' => $supplier('Apex Lifts'), 'title' => 'Lift maintenance', 'reference' => 'AX-SVC-2024-07', 'starts_on' => today()->subYears(2)->addDays(40),
            'ends_on' => today()->subYears(1)->addDays(40), 'notice_days' => 30, 'auto_renews' => true, 'renewal_months' => 12, 'annual_value_cents' => 6400_00,
            'owner_id' => $people['Sam Okafor']->id, 'notes' => 'Quarterly service of both goods lifts. Their price goes up 8% at renewal; get a second quote first.',
        ]);
        Contract::create([
            'supplier_id' => $supplier('Brightline IT'), 'title' => 'IT support and printers', 'starts_on' => today()->subMonths(17),
            'ends_on' => today()->subMonths(5), 'notice_days' => 60, 'auto_renews' => true, 'renewal_months' => 12, 'annual_value_cents' => 9000_00, 'owner_id' => $priya,
        ]);
        Contract::create([
            'supplier_id' => $supplier('CleanCo Facilities'), 'title' => 'Office cleaning', 'starts_on' => today()->subMonths(4),
            'ends_on' => today()->addMonths(8), 'notice_days' => 30, 'annual_value_cents' => 18000_00, 'owner_id' => $priya,
        ]);
        Contract::create([
            'supplier_id' => $supplier('Cheapo Electrical'), 'title' => 'Electrical consumables', 'starts_on' => today()->subYears(2),
            'ends_on' => today()->subMonths(2), 'notice_days' => 0, 'notes' => 'Not renewed after the faulty RCD batch.',
        ]);
    }

    /**
     * The equipment register: a generator and forklift tied to their
     * maintenance, a drill whose warranty ends soon, a pallet truck in
     * repair with its work order, and a retired scrubber.
     */
    private function seedEquipment($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $items = [
            ['FV-0001', 'Generator 2', 'plant', 'in_use', 'Power house', null, 'DG-77120-B', null, -2400, null, 'Service generator 2'],
            ['FV-0012', 'Forklift truck FLT-2', 'vehicles', 'in_use', 'Warehouse B', null, 'TY8FBE-44120', null, -900, 200, 'Inspect forklift chains'],
            ['FV-0107', 'Cordless drill', 'tools', 'in_store', 'Warehouse B', null, 'DCD796-5531', 'Nordic Fixings', -335, 30, null],
            ['FV-0215', 'Laptop', 'it', 'in_use', null, 'Priya Natarajan', 'PF3K29XQ', 'Brightline IT', -120, 610, null],
            ['FV-0033', 'Pallet truck', 'vehicles', 'in_repair', 'Warehouse B', null, null, null, -1500, null, null],
            ['FV-0009', 'Floor scrubber', 'plant', 'retired', null, null, null, null, -3650, null, null],
            ['FV-0058', 'Platform ladder', 'safety', 'in_use', 'Building C', null, null, null, -2100, null, null],
        ];
        // What each cost, in pence, for the asset report.
        $costs = ['FV-0001' => 1_850_000, 'FV-0012' => 2_450_000, 'FV-0107' => 18_900, 'FV-0215' => 129_900, 'FV-0033' => 64_000, 'FV-0009' => 420_000, 'FV-0058' => 21_000];

        foreach ($items as [$tag, $name, $category, $status, $where, $with, $serial, $from, $boughtDaysAgo, $warrantyInDays, $task]) {
            $equipment = Equipment::create([
                'asset_tag' => $tag, 'name' => $name, 'category' => $category, 'status' => $status, 'building_id' => $where === null ? null : $building($where),
                'assigned_to_id' => $with === null ? null : $people[$with]->id, 'serial' => $serial,
                'supplier_id' => $from === null ? null : Supplier::where('name', $from)->value('id'),
                'purchased_on' => today()->addDays($boughtDaysAgo), 'purchase_cost_cents' => $costs[$tag], 'warranty_ends_on' => $warrantyInDays === null ? null : today()->addDays($warrantyInDays),
            ]);
            if ($task !== null) {
                MaintenanceTask::where('name', $task)->update(['equipment_id' => $equipment->id]);
            }
            if ($status === 'in_repair') {
                WorkOrder::create([
                    'title' => "Repair: {$name}", 'description' => 'The hydraulic pump won’t hold; the forks sink under load.', 'building_id' => $equipment->building_id,
                    'priority' => 'high', 'status' => 'open', 'requested_by_id' => $people['Priya Natarajan']->id, 'equipment_id' => $equipment->id, 'due_on' => today()->addDays(3),
                ]);
            }
        }

        // The forklift keeps some value at the end of its life, and the scrubber was sold for scrap.
        Equipment::where('asset_tag', 'FV-0012')->update(['residual_cents' => 400_000]);
        Equipment::where('asset_tag', 'FV-0009')->update(['disposed_on' => today()->subDays(40), 'disposal_cents' => 35_000]);

        // The drill went out to Helena last month and came back; Tom has had it since Monday and is a day late.
        $drill = Equipment::where('asset_tag', 'FV-0107')->firstOrFail();
        $drill->loans()->create([
            'user_id' => $people['Helena Brandt']->id, 'lent_by_id' => $people['Priya Natarajan']->id, 'purpose' => 'Hanging signs in reception', 'due_back_on' => today()->subDays(30),
            'returned_at' => today()->subDays(31)->setTime(16, 0), 'returned_to_id' => $people['Priya Natarajan']->id, 'created_at' => today()->subDays(33)->setTime(9, 0),
        ]);
        $drill->lendTo($people['Tom Achebe'], $people['Priya Natarajan'], today()->subDay()->toDateString(), 'Fitting shelves in aisle 4')
            ->forceFill(['created_at' => today()->subDays(4)->setTime(8, 30)])->save();
    }

    /**
     * Leave: Tom waits for a decision on next week (over two of his shifts),
     * Helena is away later this month, and Sam's request was declined.
     */
    private function seedLeave($people): void
    {
        $nextMonday = today()->next('Monday');
        $requests = [
            ['Tom Achebe', 'annual', $nextMonday, $nextMonday->copy()->addDays(2), 'Moving house', 'pending', null, null],
            ['Helena Brandt', 'annual', $nextMonday->copy()->addWeeks(2), $nextMonday->copy()->addWeeks(2)->addDays(4), null, 'approved', 'Alex Morgan', null],
            ['Sam Okafor', 'annual', $nextMonday->copy()->addWeek(), $nextMonday->copy()->addWeek()->addDays(4), 'Ski trip', 'declined', 'Alex Morgan', 'The server move is that week. Could you take the week after?'],
            ['Priya Natarajan', 'sick', today()->subDays(10), today()->subDays(9), null, 'approved', 'Alex Morgan', null],
        ];

        foreach ($requests as [$who, $type, $from, $to, $reason, $status, $decidedBy, $note]) {
            LeaveRequest::create([
                'user_id' => $people[$who]->id, 'type' => $type, 'starts_on' => $from, 'ends_on' => $to, 'days' => LeaveRequest::workingDays($from, $to),
                'reason' => $reason, 'status' => $status, 'decided_by_id' => $decidedBy === null ? null : $people[$decidedBy]->id,
                'decided_at' => $decidedBy === null ? null : now()->subDay(), 'decision_note' => $note,
            ]);
        }
    }

    /**
     * Three rooms, with Alex's safety meeting today, Helena's induction
     * tomorrow morning and a weekly toolbox talk.
     */
    private function seedRooms($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $rooms = [
            'Board room' => Room::create(['name' => 'Board room', 'building_id' => $building('Building C'), 'capacity' => 12, 'features' => 'Screen, video calls']),
            'Training room' => Room::create(['name' => 'Training room', 'building_id' => $building('Building C'), 'capacity' => 24, 'features' => 'Projector, whiteboard']),
            'Gatehouse office' => Room::create(['name' => 'Gatehouse office', 'capacity' => 4]),
        ];

        // [room, booked by, title, day from today, from, to]
        $bookings = [
            ['Board room', 'Alex Morgan', 'Weekly safety meeting', 0, '14:00', '15:00'],
            ['Board room', 'Priya Natarajan', 'Supplier review: Nordic Fixings', 0, '15:30', '16:30'],
            ['Training room', 'Helena Brandt', 'New starter induction', 1, '09:00', '12:30'],
            ['Training room', 'Tom Achebe', 'Toolbox talk: working at height', 3, '07:30', '08:00'],
            ['Gatehouse office', 'Derek Lamar', 'Contractor sign-in briefing', 1, '08:00', '08:30'],
        ];
        foreach ($bookings as [$room, $who, $title, $inDays, $from, $to]) {
            $rooms[$room]->bookings()->create([
                'user_id' => $people[$who]->id, 'title' => $title,
                'starts_at' => today()->addDays($inDays)->setTimeFromTimeString($from), 'ends_at' => today()->addDays($inDays)->setTimeFromTimeString($to),
                'series_id' => $title === 'Weekly safety meeting' ? 'seed-weekly-safety-meeting' : null,
            ]);
        }

        // The safety meeting repeats for the next five weeks.
        foreach (range(1, 5) as $week) {
            $rooms['Board room']->bookings()->create([
                'user_id' => $people['Alex Morgan']->id, 'title' => 'Weekly safety meeting', 'series_id' => 'seed-weekly-safety-meeting',
                'starts_at' => today()->addWeeks($week)->setTime(14, 0), 'ends_at' => today()->addWeeks($week)->setTime(15, 0),
            ]);
        }
    }

    /**
     * A fire drill notice for everyone (half have read it), a radio change
     * for Security, and Priya's stocktake notice that Alex hasn't read yet.
     */
    private function seedAnnouncements($people): void
    {
        $security = Tag::where('name', 'Security')->firstOrFail();
        $drill = Announcement::create([
            'title' => 'Fire drill on Thursday at 11:00', 'author_id' => $people['Alex Morgan']->id, 'expires_on' => today()->addDays(7),
            'body' => "The alarm will sound for about a minute. Leave by the nearest exit and meet at assembly point B in the north car park.\n\nFire wardens: bring your hi-vis and the roll-call sheets.",
        ]);
        foreach (['Alex Morgan', 'Tom Achebe', 'Helena Brandt'] as $who) {
            $drill->markReadBy($people[$who]);
        }

        $radio = Announcement::create([
            'title' => 'Radios move to channel 4 on Monday', 'author_id' => $people['Alex Morgan']->id, 'tag_id' => $security->id,
            'body' => 'Channel 2 has interference from the new crane. From Monday 06:00, use channel 4 for patrols and the gatehouse.',
        ]);
        $radio->markReadBy($people['Alex Morgan']);

        Announcement::create([
            'title' => 'Stocktake on the 18th', 'author_id' => $people['Priya Natarajan']->id, 'created_at' => now()->subHours(3),
            'body' => 'The main store and the plant room store close at 13:00 on the 18th for the year-end count. Take out what you need for that afternoon by noon.',
        ])->markReadBy($people['Priya Natarajan']);
    }

    /**
     * The risk register: one critical, a few high and medium, one overdue
     * for review, and one closed after the barriers went in.
     */
    private function seedRisks($people): void
    {
        // [title, category, likelihood, impact, owner, review in days, mitigation, status]
        $risks = [
            ['Forklift strikes a pedestrian in the warehouse', 'safety', 3, 5, 'Priya Natarajan', 40, 'Marked walkways, banksman for reversing, speed limit 5 km/h. Barriers in aisle 4 on order.', 'open'],
            ['Fire spreads from the battery charging area', 'safety', 2, 5, 'Alex Morgan', -3, 'Charging only in the fenced area with a heat detector; monthly thermal check.', 'open'],
            ['Intruder gets in through the north gate while the camera is down', 'security', 4, 4, 'Derek Lamar', 14, 'Extra patrol on the north fence until camera 14 is back.', 'open'],
            ['Generator 2 fails during a power cut', 'operational', 2, 4, 'Sam Okafor', 60, 'Six-monthly service and monthly test run.', 'open'],
            ['Overspend on the facilities budget', 'financial', 3, 3, 'Alex Morgan', 30, 'Purchase orders over budget need a second approval.', 'open'],
            ['Training certificates lapse unnoticed', 'compliance', 3, 2, 'Helena Brandt', 90, 'Calendar shows training running out; compliance report each month.', 'open'],
            ['Diesel spill at the fuel point', 'environmental', 1, 4, 'Tom Achebe', 120, 'Spill kit at the pump; bunded tank.', 'open'],
            ['Racking collapse in aisle 4', 'safety', 1, 5, 'Priya Natarajan', null, 'Top rack re-anchored after the incident; yearly racking inspection.', 'closed'],
        ];

        foreach ($risks as [$title, $category, $likelihood, $impact, $owner, $reviewIn, $mitigation, $status]) {
            $risk = Risk::create([
                'title' => $title, 'category' => $category, 'likelihood' => $likelihood, 'impact' => $impact, 'owner_id' => $people[$owner]->id,
                'mitigation' => $mitigation, 'status' => $status, 'review_on' => $reviewIn === null ? null : today()->addDays($reviewIn),
                'closed_at' => $status === 'closed' ? now()->subDays(5) : null,
            ]);
            if ($title === 'Forklift strikes a pedestrian in the warehouse') {
                $risk->reviews()->create(['user_id' => $people['Priya Natarajan']->id, 'likelihood' => 4, 'impact' => 5, 'note' => 'Near miss in aisle 4; raised likelihood.', 'created_at' => now()->subMonths(2)]);
                $risk->reviews()->create(['user_id' => $people['Priya Natarajan']->id, 'likelihood' => 3, 'impact' => 5, 'note' => 'Walkways repainted and speed limit signs up.', 'created_at' => now()->subWeeks(3)]);
            }
        }
    }

    /**
     * Things found around the site: held, one past its hold, one returned.
     */
    private function seedLostProperty($people): void
    {
        // [description, category, building, where, found days ago, status, returned to]
        $items = [
            ['Black rucksack with a red keyring', 'bag', 'Warehouse B', 'Loading bay 2', 1, 'held', null],
            ['Set of keys on a Fort Vale lanyard', 'keys', 'Building C', 'Canteen, by the till', 3, 'held', null],
            ['Grey hi-vis jacket, size L', 'clothing', null, 'Car park, row F', 12, 'held', null],
            ['Silver phone in a blue case', 'electronics', 'Building C', 'Meeting room 1.04', 6, 'returned', 'Sam Okafor'],
            ['Umbrella, black', 'other', null, 'Gatehouse', 120, 'held', null],
        ];

        foreach ($items as [$description, $category, $building, $where, $daysAgo, $status, $returnedTo]) {
            LostItem::create([
                'description' => $description, 'category' => $category, 'building_id' => $building === null ? null : Building::where('name', $building)->value('id'),
                'found_where' => $where, 'found_at' => now()->subDays($daysAgo)->setTime(9, 30), 'logged_by_id' => $people['Derek Lamar']->id,
                'kept_in' => 'Gatehouse cabinet', 'status' => $status, 'returned_to' => $returnedTo,
                'closed_by_id' => $status === 'held' ? null : $people['Derek Lamar']->id, 'closed_at' => $status === 'held' ? null : now()->subDays($daysAgo - 1),
            ]);
        }
    }

    /**
     * The key cabinet: Security gives keys out; a plant room copy is out
     * with Tom and late, the server room key is restricted.
     */
    private function seedKeys($people): void
    {
        $security = Tag::where('name', 'Security')->first();
        $security?->update(['permissions' => array_values(array_unique([...$security->permissions ?? [], 'keys.view', 'keys.create', 'keys.edit']))]);
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');

        // [code, opens, building, copies, restricted, kept in]
        $keys = [
            ['K-001', 'Main gate padlock', null, 3, false, 'Gatehouse key safe, hook 1'],
            ['K-014', 'Plant room, door C0.04', 'Building C', 2, false, 'Gatehouse key safe, hook 14'],
            ['K-020', 'Server room', 'Building C', 1, true, 'Facilities manager’s safe'],
            ['K-031', 'Warehouse B roller shutter', 'Warehouse B', 2, false, 'Gatehouse key safe, hook 31'],
            ['K-045', 'Generator enclosure', 'Power house', 1, false, 'Gatehouse key safe, hook 45'],
        ];
        foreach ($keys as [$code, $opens, $where, $copies, $restricted, $keptIn]) {
            SiteKey::create(['code' => $code, 'opens' => $opens, 'building_id' => $where === null ? null : $building($where), 'copies' => $copies, 'restricted' => $restricted, 'kept_in' => $keptIn]);
        }

        $key = fn (string $code): SiteKey => SiteKey::where('code', $code)->sole();
        $key('K-014')->issues()->create(['user_id' => $people['Tom Achebe']->id, 'issued_by_id' => $people['Derek Lamar']->id, 'due_back_on' => today()->subDay(), 'purpose' => 'Pump repair', 'created_at' => now()->subDays(3)]);
        $key('K-001')->issues()->create(['user_id' => $people['Sam Okafor']->id, 'issued_by_id' => $people['Derek Lamar']->id, 'purpose' => 'Early shift opening']);
        $key('K-020')->issues()->create(['user_id' => $people['Sam Okafor']->id, 'issued_by_id' => $people['Derek Lamar']->id, 'purpose' => 'Switch replacement',
            'created_at' => now()->subDays(20), 'returned_at' => now()->subDays(19), 'received_by_id' => $people['Derek Lamar']->id]);
    }

    /**
     * Permits to work: hot work going on now, a confined space entry waiting
     * for approval, one left open past its end, and a closed one.
     */
    private function seedPermits($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [type, title, building, location, done by, starts in hours, hours, status, requester, decider, closed note]
        $permits = [
            ['hot_work', 'Weld new bracket on conveyor 3', 'Warehouse B', 'Bay 2, conveyor 3', 'Tom Achebe', -2, 8, 'approved', 'Tom Achebe', 'Priya Natarajan', null],
            ['confined_space', 'Inspect the inside of water tank 2', 'Power house', 'Water tank 2', 'Hydro Repairs Ltd', 22, 6, 'requested', 'Sam Okafor', null, null],
            ['electrical', 'Replace distribution board DB-4', 'Building C', 'Riser cupboard, floor 2', 'Brightline IT', -30, 6, 'approved', 'Sam Okafor', 'Alex Morgan', null],
            ['height', 'Clear the gutters on the north roof', 'Warehouse B', 'North roof', 'CleanCo Facilities', -170, 5, 'closed', 'Helena Brandt', 'Alex Morgan', 'Harness returned, area reopened.'],
        ];
        foreach ($permits as [$type, $title, $where, $location, $doneBy, $startsIn, $hours, $status, $requester, $decider, $closeNote]) {
            $startsAt = now()->startOfHour()->addHours($startsIn);
            WorkPermit::create([
                'type' => $type, 'title' => $title, 'building_id' => $building($where), 'location' => $location, 'done_by' => $doneBy,
                'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHours($hours), 'checks' => WorkPermit::TYPES[$type]['checks'], 'status' => $status,
                'requested_by_id' => $people[$requester]->id, 'created_at' => $startsAt->copy()->subDay(),
                'decided_by_id' => $decider === null ? null : $people[$decider]->id, 'decided_at' => $decider === null ? null : $startsAt->copy()->subHours(3),
                'closed_by_id' => $closeNote === null ? null : $people[$requester]->id, 'closed_at' => $closeNote === null ? null : $startsAt->copy()->addHours($hours),
                'close_note' => $closeNote,
            ]);
        }
    }

    private function seedMaintenance($people): void
    {
        $tasks = [
            ['Test the fire alarm', 'Building C', 7, -1, 'Tom Achebe', 'Press the test button at panel C1 and check every sounder on floors 1–3.'],
            ['Check emergency lighting', 'All buildings', 30, 0, 'Tom Achebe', null],
            ['Service generator 2', 'Power house', 182, 40, 'Sam Okafor', 'Oil and filter change; log the run hours.'],
            ['Inspect forklift chains', 'Warehouse B', 30, 5, 'Priya Natarajan', null],
            ['Calibrate dosimeters', 'Radiation lab', 365, 120, 'Helena Brandt', null],
        ];

        foreach ($tasks as [$name, $asset, $every, $dueInDays, $assignee, $instructions]) {
            $task = MaintenanceTask::create([
                'name' => $name, 'asset' => $asset, 'every_days' => $every, 'next_due_on' => today()->addDays($dueInDays - $every),
                'assignee_id' => $people[$assignee]->id, 'instructions' => $instructions,
                'building_id' => Building::where('name', $asset)->value('id'),
            ]);
            $task->markDone(today()->addDays($dueInDays - $every), $people[$assignee], null);
        }
    }

    /**
     * An open near miss, one being investigated and a closed injury.
     */
    private function seedIncidents($people): void
    {
        Incident::create([
            'title' => 'Pallet slipped off the top rack in aisle 4', 'type' => 'near_miss', 'severity' => 'medium', 'location' => 'Aisle 4', 'building_id' => Building::where('name', 'Warehouse B')->value('id'),
            'occurred_at' => now()->subHours(3), 'description' => "A pallet of filters slid off the top rack while the forklift was reversing. Nobody was in the aisle.\nThe area is taped off.",
            'reported_by_id' => $people['Priya Natarajan']->id,
        ]);

        $gate = Incident::create([
            'title' => 'North gate found unlocked overnight', 'type' => 'security', 'severity' => 'high', 'location' => 'North gate', 'building_id' => Building::where('name', 'Gatehouse')->value('id'),
            'occurred_at' => now()->subDays(2)->setTime(5, 40), 'description' => 'Found the north gate unlocked on the morning patrol. Camera 14 was offline, so no footage.',
            'reported_by_id' => $people['Tom Achebe']->id,
        ]);
        $gate->applyChanges(['status' => 'investigating', 'owner_id' => $people['Derek Lamar']->id], $people['Derek Lamar']);
        $gate->notes()->create(['user_id' => $people['Derek Lamar']->id, 'body' => 'Spoke to the night shift. The lock was checked at 22:00. Waiting for IT about the camera.']);

        $cut = Incident::create([
            'title' => 'Cut hand on a sheet metal edge', 'type' => 'injury', 'severity' => 'low', 'location' => 'Bench 3', 'building_id' => Building::where('name', 'Workshop')->value('id'),
            'occurred_at' => now()->subDays(23)->setTime(14, 10), 'description' => 'Minor cut while handling sheet metal without gloves. First aid given on site.',
            'reported_by_id' => $people['Helena Brandt']->id,
        ]);
        $cut->applyChanges(['owner_id' => $people['Alex Morgan']->id], $people['Alex Morgan']);
        $cut->update(['outcome' => 'Cut-resistant gloves are now kept at the bench, and the toolbox talk covered handling sheet metal.']);
        $cut->applyChanges(['status' => 'closed'], $people['Alex Morgan']);
    }

    /**
     * Five vehicles: one with its service overdue, one with its MOT coming up,
     * one off the road; mileage for the vans.
     */
    private function seedFleet($people): void
    {
        // [registration, make and model, kind, status, driver, MOT in days, service in days, odometer readings (days ago => miles)]
        $vehicles = [
            ['LK70PRN', 'Ford Transit Custom', 'van', 'active', 'Tom Achebe', 140, -6, [330 => 41200, 180 => 47950, 30 => 52300, 2 => 53110]],
            ['HN19DEX', 'Nissan Leaf', 'car', 'active', null, 12, 75, [300 => 18200, 60 => 24110]],
            ['YD68TRG', 'VW Caddy', 'van', 'active', 'Sam Okafor', 210, 95, [200 => 88400, 10 => 96015]],
            ['FL-03', 'Linde H25 forklift', 'forklift', 'active', 'Priya Natarajan', null, 20, []],
            ['MX15ABC', 'Toyota Hilux', 'truck', 'off_road', null, -40, -70, [400 => 120400]],
        ];
        foreach ($vehicles as [$registration, $makeModel, $kind, $status, $driver, $motIn, $serviceIn, $readings]) {
            $vehicle = Vehicle::create([
                'registration' => ParkingPermit::normaliseRegistration($registration), 'make_model' => $makeModel, 'kind' => $kind, 'status' => $status,
                'user_id' => $driver ? $people[$driver]->id : null, 'mot_due_on' => $motIn === null ? null : today()->addDays($motIn),
                'service_due_on' => today()->addDays($serviceIn), 'notes' => $status === 'off_road' ? 'Gearbox fault; waiting for a quote.' : null,
            ]);
            foreach ($readings as $daysAgo => $odometer) {
                $vehicle->readings()->create(['read_on' => today()->subDays($daysAgo), 'odometer' => $odometer, 'user_id' => $people['Alex Morgan']->id]);
            }
        }
    }

    /**
     * Six call points tested in turn each week, one failed test since fixed,
     * and two drills, the older one slow.
     */
    private function seedFireSafety($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $points = collect([
            ['CP-01', 'Main entrance, by reception', 'Building C'],
            ['CP-02', 'First floor, top of the east stairs', 'Building C'],
            ['CP-03', 'Canteen fire exit', 'Building C'],
            ['CP-04', 'Roller door, bay 1', 'Warehouse B'],
            ['CP-05', 'Rear fire exit by the compressor', 'Power house'],
            ['CP-06', 'Inside the gatehouse door', 'Gatehouse'],
        ])->map(fn (array $point): FireCallPoint => FireCallPoint::create(['code' => $point[0], 'location' => $point[1], 'building_id' => $building($point[2])]));

        foreach (range(9, 1) as $weeksAgo) {
            $point = $points[(9 - $weeksAgo) % $points->count()];
            $failed = $weeksAgo === 9;
            FireAlarmTest::create([
                'fire_call_point_id' => $point->id, 'tested_at' => today()->subWeeks($weeksAgo)->addDays(2)->setTime(10, 0),
                'passed' => ! $failed, 'note' => $failed ? 'Sounder by reception too quiet; replaced the next day.' : null, 'user_id' => $people['Tom Achebe']->id,
            ]);
        }

        FireDrill::create(['held_at' => today()->subMonths(8)->setTime(11, 30), 'evacuation_seconds' => 214, 'people_count' => 76,
            'notes' => 'The power house could not hear the sounder over the compressor.', 'user_id' => $people['Tom Achebe']->id]);
        FireDrill::create(['held_at' => today()->subMonths(2)->setTime(14, 15), 'evacuation_seconds' => 158, 'people_count' => 81,
            'notes' => 'Better. Visitors were slow to leave the meeting rooms.', 'user_id' => $people['Tom Achebe']->id]);

        foreach ([
            ['FE-01', 'water', 'Main entrance, by reception', 'Building C', 5],
            ['FE-02', 'co2', 'Server room door', 'Building C', 5],
            ['FE-03', 'wet_chemical', 'Canteen kitchen', 'Building C', 11],
            ['FE-04', 'foam', 'Roller door, bay 1', 'Warehouse B', 13],
            ['FE-05', 'powder', 'By the compressor', 'Power house', 2],
            ['FE-06', 'co2', 'Gatehouse desk', 'Gatehouse', null],
        ] as [$code, $type, $location, $buildingName, $monthsAgo]) {
            FireExtinguisher::create(['code' => $code, 'type' => $type, 'location' => $location, 'building_id' => $building($buildingName),
                'last_serviced_on' => $monthsAgo === null ? null : today()->subMonths($monthsAgo)->subDays(4)]);
        }
    }

    /**
     * Three checklists; a finished warehouse walk with a failure and an action
     * raised for it, a clean first aid check, and one still being done.
     */
    private function seedInspections($people): void
    {
        $warehouse = InspectionTemplate::create(['name' => 'Weekly warehouse walk', 'description' => 'Aisles, racking and fire points in the stores.', 'items' => [
            'Aisles and walkways clear', 'Racking undamaged, no bent uprights', 'Pallets stacked within the marked height',
            'Fire extinguishers in place and in date', 'Fire exits unlocked and clear', 'Spill kit stocked', 'Lighting working',
        ]]);
        $firstAid = InspectionTemplate::create(['name' => 'Monthly first aid kit check', 'items' => [
            'Kit in its marked place', 'Contents match the list in the lid', 'Nothing past its date', 'Eye wash bottles sealed',
        ]]);
        InspectionTemplate::create(['name' => 'Ladder pre-use check', 'description' => 'Before every use of a ladder or step.', 'items' => [
            'Feet present and not worn', 'Stiles straight and undamaged', 'Rungs or treads firm', 'Locking bars work',
        ]]);

        $walk = Inspection::start($warehouse, $people['Sam Okafor'], ['building_id' => Building::where('name', 'Warehouse B')->value('id')]);
        foreach ($walk->items as $item) {
            $failed = in_array($item->position, [2, 4], true);
            $item->update(['result' => $failed ? 'fail' : 'pass', 'note' => match ($item->position) {
                2 => 'Upright in bay 6 bent at forklift height.', 4 => 'Extinguisher by door 3 last serviced 14 months ago.', default => null,
            }]);
        }
        $walk->update(['completed_at' => now()->subDays(3)->setTime(9, 40), 'created_at' => now()->subDays(3)->setTime(9, 5)]);
        CorrectiveAction::create([
            'inspection_item_id' => $walk->items[1]->id, 'title' => 'Get bay 6 racking inspected and the upright replaced',
            'owner_id' => $people['Derek Lamar']->id, 'due_on' => today()->addDays(4), 'created_by_id' => $people['Priya Natarajan']->id,
        ]);

        $kit = Inspection::start($firstAid, $people['Helena Brandt'], ['building_id' => Building::where('name', 'Building C')->value('id'), 'location' => 'Ground floor kitchen']);
        $kit->items()->update(['result' => 'pass']);
        $kit->update(['completed_at' => now()->subDays(12)->setTime(15, 0)]);

        $ongoing = Inspection::start($firstAid, $people['Tom Achebe'], ['building_id' => Building::where('name', 'Gatehouse')->value('id')]);
        $ongoing->items()->where('position', '<=', 2)->update(['result' => 'pass']);
    }

    /**
     * Fourteen months of collections: general waste and food weekly, cardboard
     * fortnightly, mixed recycling monthly and scrap metal now and then, with
     * recycling slowly improving.
     */
    private function seedWaste($people): void
    {
        // [stream, every so many days, kg around, contractor]
        $streams = [
            ['general', 7, 420, 'Northside Waste'], ['food', 7, 60, 'Northside Waste'], ['cardboard', 14, 380, 'GreenCycle'],
            ['mixed', 28, 520, 'GreenCycle'], ['metal', 56, 900, 'Lamar & Sons Metals'], ['wood', 42, 650, 'GreenCycle'], ['electrical', 120, 140, 'GreenCycle'],
        ];
        $start = today()->subMonths(14)->startOfMonth();
        $note = 1000;
        foreach ($streams as [$stream, $every, $around, $contractor]) {
            for ($day = $start->copy()->addDays(crc32($stream) % $every); $day->lte(today()); $day->addDays($every)) {
                $wobble = (crc32($stream.$day->toDateString()) % 41 - 20) / 100;
                $trend = $stream === 'general' ? 1.15 - 0.3 * $start->diffInDays($day) / $start->diffInDays(today()) : 1;
                WasteCollection::create([
                    'collected_on' => $day->copy(), 'stream' => $stream, 'weight_kg' => round($around * (1 + $wobble) * $trend, 1),
                    'contractor' => $contractor, 'transfer_note' => 'WTN-'.++$note, 'user_id' => $people['Priya Natarajan']->id,
                ]);
            }
        }
    }

    /**
     * PPE for the people on the floor: boots and hi-vis for everyone in
     * operations, some due soon, gloves overdue, one old pair of boots replaced.
     */
    private function seedPpe($people): void
    {
        // [person, kind, make, size, quantity, issued days ago]
        $issues = [
            ['Tom Achebe', 'boots', 'Dewalt Titanium S3', '9', 1, 340], ['Tom Achebe', 'hi_vis', 'Class 2 vest', 'L', 2, 200], ['Tom Achebe', 'gloves', 'Cut level C', '9', 6, 120],
            ['Sam Okafor', 'boots', 'Caterpillar Holton', '10', 1, 90], ['Sam Okafor', 'hard_hat', 'JSP EVO3', null, 1, 700], ['Sam Okafor', 'ear', '3M Peltor X4', null, 1, 400],
            ['Derek Lamar', 'boots', 'Dewalt Titanium S3', '11', 1, 355], ['Derek Lamar', 'harness', 'Kratos full body', 'M/L', 1, 1500], ['Derek Lamar', 'glasses', null, null, 2, 30],
            ['Priya Natarajan', 'hi_vis', 'Class 2 jacket', 'M', 1, 380], ['Helena Brandt', 'mask', 'FFP3', null, 10, 60],
        ];
        foreach ($issues as [$person, $kind, $make, $size, $quantity, $daysAgo]) {
            $issuedOn = today()->subDays($daysAgo);
            PpeIssue::create([
                'user_id' => $people[$person]->id, 'kind' => $kind, 'description' => $make, 'size' => $size, 'quantity' => $quantity,
                'issued_on' => $issuedOn, 'replace_by' => PpeIssue::suggestedReplaceBy($kind, $issuedOn), 'issued_by_id' => $people['Priya Natarajan']->id,
            ]);
        }
        PpeIssue::create([
            'user_id' => $people['Sam Okafor']->id, 'kind' => 'boots', 'description' => 'Caterpillar Holton', 'size' => '10', 'quantity' => 1,
            'issued_on' => today()->subDays(455), 'replace_by' => today()->subDays(90), 'returned_on' => today()->subDays(90),
            'note' => 'Sole split.', 'issued_by_id' => $people['Priya Natarajan']->id,
        ]);
    }

    /**
     * Three policies: lone working at version 2 (most people confirmed only
     * version 1), IT acceptable use confirmed by most, and key handling for
     * Security.
     */
    private function seedPolicies($people): void
    {
        $helena = $people['Helena Brandt'];
        $loneWorking = new PolicyDocument(['title' => 'Lone working', 'summary' => 'Working on your own on site, out of hours or away from the site.', 'owner_id' => $helena->id]);
        $loneWorking->publish(implode("\n\n", [
            'This policy covers anyone who works without a colleague close by: night security, early starts in the workshop, and site visits on your own.',
            'Before you start, tell the gatehouse where you will be and when you expect to finish. Check in with the gatehouse every 4 hours by radio or phone.',
            'Do not work at height, in a confined space or on live electrical equipment on your own. These need a permit to work and a second person.',
            'If you miss a check-in, the gatehouse will call you, then come and find you after 15 minutes.',
        ]), null, $helena);
        $loneWorking->versions()->update(['published_at' => now()->subMonths(5)]);
        foreach (['Alex Morgan', 'Tom Achebe', 'Sam Okafor', 'Derek Lamar', 'Priya Natarajan'] as $name) {
            $loneWorking->acknowledgements()->create(['user_id' => $people[$name]->id, 'version' => 1, 'acknowledged_at' => now()->subMonths(5)->addDays(strlen($name))]);
        }
        $loneWorking->publish(str_replace('every 4 hours', 'every 2 hours', $loneWorking->body), 'Check in every 2 hours instead of every 4.', $helena);
        $loneWorking->versions()->where('version', 2)->update(['published_at' => now()->subDays(6)]);
        foreach (['Tom Achebe', 'Helena Brandt'] as $name) {
            $loneWorking->acknowledgements()->create(['user_id' => $people[$name]->id, 'version' => 2, 'acknowledged_at' => now()->subDays(4)]);
        }

        $it = new PolicyDocument(['title' => 'IT acceptable use', 'summary' => 'Using company laptops, phones, email and the internet.', 'owner_id' => $people['Alex Morgan']->id]);
        $it->publish(implode("\n\n", [
            'Company devices are for work. Light personal use is fine if it doesn\u{2019}t get in the way of your job.',
            'Lock your screen when you step away. Never share your password, and never write it down by your desk.',
            'Report a lost device or a suspicious email to the helpdesk straight away; don\u{2019}t forward it to colleagues.',
        ]), null, $people['Alex Morgan']);
        foreach (['Tom Achebe', 'Sam Okafor', 'Derek Lamar', 'Priya Natarajan', 'Helena Brandt'] as $name) {
            $it->acknowledgements()->create(['user_id' => $people[$name]->id, 'version' => 1, 'acknowledged_at' => now()->subDays(20 + strlen($name))]);
        }

        $keys = new PolicyDocument(['title' => 'Key handling', 'summary' => 'Issuing and returning site keys.', 'tag_id' => Tag::where('name', 'Security')->value('id'), 'owner_id' => $people['Tom Achebe']->id]);
        $keys->publish('Every key out is signed for in the key register. Master keys never leave the site and are never lent on.', null, $people['Tom Achebe']);
    }

    /**
     * Overtime: last month approved for payroll, two claims this week waiting,
     * one rejected.
     */
    private function seedOvertime($people): void
    {
        $alex = $people['Alex Morgan'];
        // [person, days ago, hours, rate, reason, status]
        $claims = [
            ['Tom Achebe', 40, 4, '1.5', 'Covered the night shift for Sam', 'approved'],
            ['Tom Achebe', 33, 2.5, '1.5', 'Stayed for the late delivery', 'approved'],
            ['Sam Okafor', 36, 8, '2.0', 'Sunday stocktake in the plant room', 'approved'],
            ['Derek Lamar', 30, 3, '1.5', 'Boiler breakdown callout', 'approved'],
            ['Derek Lamar', 12, 1.5, '1.5', 'Finished the bay 6 racking', 'approved'],
            ['Priya Natarajan', 9, 2, '1.0', 'Year-end supplier review', 'rejected'],
            ['Tom Achebe', 2, 3.5, '1.5', 'Covered the gatehouse after the drill', 'pending'],
            ['Sam Okafor', 1, 6, '2.0', 'Sunday: shutdown of the compressor', 'pending'],
        ];
        foreach ($claims as [$person, $daysAgo, $hours, $rate, $reason, $status]) {
            OvertimeClaim::create([
                'user_id' => $people[$person]->id, 'worked_on' => today()->subDays($daysAgo), 'hours' => $hours, 'rate' => $rate, 'reason' => $reason, 'status' => $status,
                'decided_by_id' => $status === 'pending' ? null : $alex->id, 'decided_at' => $status === 'pending' ? null : today()->subDays($daysAgo - 1)->setTime(9, 0),
                'decision_note' => $status === 'rejected' ? 'Office hours work; take the time back instead.' : null,
            ]);
        }
    }

    /**
     * Expense claims: a month of approved ones and a few waiting. No receipt
     * files are seeded, so the larger waiting claim shows as needing one.
     */
    private function seedExpenses($people): void
    {
        $alex = $people['Alex Morgan'];
        // [person, days ago, category, pence, merchant, description, status]
        $claims = [
            ['Tom Achebe', 38, 'travel', 2340, 'Northern Rail', 'Train to the Leeds depot audit', 'approved'],
            ['Derek Lamar', 35, 'equipment', 1899, 'Screwfix', 'Replacement crimping tool', 'approved'],
            ['Priya Natarajan', 31, 'meals', 1450, 'Pret', 'Lunch at the supplier review', 'approved'],
            ['Sam Okafor', 20, 'parking', 850, 'NCP Piccadilly', 'Parking for the customs office visit', 'approved'],
            ['Derek Lamar', 8, 'training', 3200, null, 'Electrical regulations handbook', 'rejected'],
            ['Tom Achebe', 3, 'parking', 600, 'Council car park', 'Parking at the Building C contractor meeting', 'pending'],
            ['Sam Okafor', 2, 'accommodation', 8900, 'Premier Inn', 'Night before the early Hull shipment', 'pending'],
        ];
        foreach ($claims as [$person, $daysAgo, $category, $cents, $merchant, $description, $status]) {
            ExpenseClaim::create([
                'user_id' => $people[$person]->id, 'spent_on' => today()->subDays($daysAgo), 'category' => $category, 'amount_cents' => $cents,
                'merchant' => $merchant, 'description' => $description, 'status' => $status,
                'decided_by_id' => $status === 'pending' ? null : $alex->id, 'decided_at' => $status === 'pending' ? null : today()->subDays($daysAgo - 2)->setTime(10, 0),
                'decision_note' => $status === 'rejected' ? 'Order it through a purchase order instead.' : null,
            ]);
        }

        // Mileage: [person, days ago, from, to, return, purpose, one-way miles, passengers, status]
        $journeys = [
            ['Tom Achebe', 40, 'Building C', 'Leeds depot', true, 'Depot audit', 42, 1, 'approved'],
            ['Sam Okafor', 26, 'Warehouse B', 'Hull docks', true, 'Customs inspection', 38.5, 0, 'approved'],
            ['Derek Lamar', 12, 'Workshop', 'Electrical wholesaler', false, 'Collect switchgear', 14, 0, 'approved'],
            ['Tom Achebe', 4, 'Building C', 'Sheffield supplier', true, 'Quarterly supplier review', 36, 2, 'pending'],
        ];
        foreach ($journeys as [$person, $daysAgo, $from, $to, $return, $purpose, $oneWay, $passengers, $status]) {
            $miles = $oneWay * ($return ? 2 : 1);
            $on = today()->subDays($daysAgo);
            $price = MileageJourney::price('car', $miles, $passengers, MileageJourney::fullRateMilesLeft($people[$person]->id, $on));
            $claim = ExpenseClaim::create([
                'user_id' => $people[$person]->id, 'spent_on' => $on, 'category' => 'mileage', 'amount_cents' => $price['pence'],
                'description' => "{$from} to {$to}".($return ? ' and back' : '').": {$purpose}", 'status' => $status,
                'decided_by_id' => $status === 'pending' ? null : $alex->id, 'decided_at' => $status === 'pending' ? null : today()->subDays($daysAgo - 2)->setTime(10, 0),
            ]);
            MileageJourney::create([
                'user_id' => $people[$person]->id, 'expense_claim_id' => $claim->id, 'travelled_on' => $on, 'from_place' => $from, 'to_place' => $to,
                'is_return' => $return, 'purpose' => $purpose, 'vehicle' => 'car', 'miles' => $miles, 'passengers' => $passengers,
                'full_rate_miles' => $price['full'], 'reduced_rate_miles' => $price['reduced'],
            ]);
        }
    }

    /**
     * The mailroom: a few things waiting (one for days), and some collected.
     */
    private function seedParcels($people): void
    {
        $reception = $people['Priya Natarajan'];
        // [for, size, carrier, sender, shelf, hours ago, collected hours ago, collected by]
        $parcels = [
            ['Alex Morgan', 'small', 'DPD', 'Screwfix', 'A1', 2, null, null],
            ['Tom Achebe', 'large', 'DHL', 'RS Components', 'Floor', 5, null, null],
            ['Derek Lamar', 'letter', 'Royal Mail', 'HMRC', 'Pigeonholes', 100, null, null],
            ['Sam Okafor', 'small', 'Evri', 'Amazon', 'A3', 30, 26, null],
            ['Alex Morgan', 'letter', 'Royal Mail', 'NatWest', null, 72, 70, 'Alex Morgan'],
            ['Derek Lamar', 'pallet', 'Palletways', 'Toolstation Trade', 'Goods in', 50, 47, 'Tom Achebe'],
        ];
        foreach ($parcels as [$for, $size, $carrier, $sender, $shelf, $hoursAgo, $collectedHoursAgo, $collectedBy]) {
            Parcel::create([
                'user_id' => $people[$for]->id, 'size' => $size, 'carrier' => $carrier, 'sender' => $sender, 'shelf' => $shelf,
                'received_at' => now()->subHours($hoursAgo), 'received_by_id' => $reception->id,
                'collected_at' => $collectedHoursAgo === null ? null : now()->subHours($collectedHoursAgo),
                'collected_by' => $collectedHoursAgo === null ? null : ($collectedBy ?? $for),
                'handed_over_by_id' => $collectedHoursAgo === null ? null : $reception->id,
            ]);
        }
    }

    /**
     * The COSHH register: a handful of substances, one overdue for review,
     * one due soon and one no longer kept.
     */
    private function seedSubstances($people): void
    {
        $derek = $people['Derek Lamar'];
        // [name, supplier, hazards, stored, quantity, used for, controls, first aid, months since review, archived]
        $substances = [
            ['Heavy-duty degreaser', 'Arrow Chemicals', ['harmful', 'environment'], 'Chemical store, Warehouse B', '4 × 5 L', 'Cleaning engine parts in the workshop', "Use in a ventilated area.\nNitrile gloves and goggles.", 'Eyes: rinse with water for 15 minutes. Skin: wash with soap and water.', 3, false],
            ['Sodium hypochlorite (bleach)', 'Bunzl Cleaning', ['corrosive', 'environment'], 'Cleaners’ cupboard, Building C', '6 × 5 L', 'Washroom cleaning', "Never mix with acids or ammonia.\nGloves and goggles.", 'Eyes: rinse for 15 minutes and get medical help.', 11.5, false],
            ['Acetylene', 'BOC', ['flammable', 'gas'], 'Gas cage, Power house', '2 cylinders', 'Welding and cutting', "Hot work permit needed.\nStore upright, chained, away from oxygen.", 'Burns: cool with water for 20 minutes.', 14, false],
            ['Two-pack epoxy floor paint', 'Watco', ['harmful', 'health', 'flammable'], 'Paint store, Warehouse B', '3 kits', 'Repainting the loading bay floor', 'Ventilate; respirator with A2 filter.', 'Move to fresh air. Get medical help if breathing is difficult.', 6, false],
            ['Hydraulic oil ISO 46', 'Morris Lubricants', ['environment'], 'Plant room', '1 × 205 L drum', 'Forklift and dock leveller top-ups', 'Drip tray; spill kit next to the drum.', 'Skin: wash with soap and water.', 2, false],
            ['Chlorine tablets', 'Pool Supplies Ltd', ['oxidising', 'corrosive', 'toxic'], 'Plant room', null, 'Old water treatment', null, null, 20, true],
        ];
        foreach ($substances as [$name, $supplier, $hazards, $stored, $quantity, $usedFor, $controls, $firstAid, $monthsAgo, $archived]) {
            Substance::create([
                'name' => $name, 'supplier' => $supplier, 'hazards' => $hazards, 'stored_at' => $stored, 'quantity' => $quantity, 'used_for' => $usedFor,
                'controls' => $controls, 'first_aid' => $firstAid, 'owner_id' => $derek->id,
                'reviewed_on' => today()->subDays((int) round($monthsAgo * 30.4)),
                'archived_at' => $archived ? now()->subMonths(4) : null,
            ]);
        }
    }

    /**
     * First aid: four kits (one overdue, one short) and a few treatments.
     */
    private function seedFirstAid($people): void
    {
        $priya = $people['Priya Natarajan'];
        // [name, where, days since last check, fully stocked, note]
        $kits = [
            ['Reception kit', 'Behind the reception desk, Building C', 12, true, null],
            ['Warehouse B kit', 'Wall by the goods-in door', 20, false, 'Out of eye wash pods; ordered more'],
            ['Workshop kit', 'Power house workshop, by the sink', 40, true, null],
            ['Gatehouse kit', 'Gatehouse office', 5, true, 'Restocked plasters'],
        ];
        foreach ($kits as [$name, $where, $daysAgo, $stocked, $note]) {
            FirstAidKit::create(['name' => $name, 'location' => $where])->checks()->create([
                'checked_at' => now()->subDays($daysAgo)->setTime(9, 30), 'fully_stocked' => $stocked, 'note' => $note, 'user_id' => $priya->id,
            ]);
        }

        // [person or visitor, days ago, where, injury, treatment, outcome]
        $treatments = [
            ['Tom Achebe', 2, 'Warehouse B, bay 4', 'Cut to left thumb on a pallet strap', 'Cleaned and dressed', 'work'],
            ['Visitor: Jo Brennan (Arrow Chemicals)', 9, 'Car park', 'Twisted ankle stepping off the kerb', 'Ice pack and rest', 'home'],
            ['Sam Okafor', 16, 'Plant room', 'Hydraulic oil in the eye', 'Eye wash for 15 minutes', 'hospital'],
            ['Derek Lamar', 30, 'Workshop', 'Minor burn to the forearm', 'Cooled under water for 20 minutes, dressed', 'work'],
        ];
        foreach ($treatments as [$who, $daysAgo, $where, $injury, $treatment, $outcome]) {
            $visitor = str_starts_with($who, 'Visitor: ') ? substr($who, 9) : null;
            FirstAidTreatment::create([
                'occurred_at' => now()->subDays($daysAgo)->setTime(11, 15), 'user_id' => $visitor === null ? $people[$who]->id : null, 'patient_name' => $visitor,
                'location' => $where, 'injury' => $injury, 'treatment' => $treatment, 'outcome' => $outcome, 'treated_by_id' => $priya->id,
            ]);
        }
    }

    /**
     * Two banks of lockers, a few held and one out of order.
     */
    private function seedLockers($people): void
    {
        $changing = LockerBank::create(['name' => 'Changing room B', 'location' => 'Warehouse B, ground floor', 'prefix' => 'B']);
        $changing->lockers()->createMany(collect(range(1, 24))->map(fn (int $number): array => ['number' => $number])->all());
        $office = LockerBank::create(['name' => 'Gatehouse', 'location' => 'Gatehouse, by the staff door', 'prefix' => 'G']);
        $office->lockers()->createMany(collect(range(1, 8))->map(fn (int $number): array => ['number' => $number])->all());

        foreach ([['B', 3, 'Tom Achebe', 210], ['B', 4, 'Sam Okafor', 160], ['B', 11, 'Derek Lamar', 400], ['G', 1, 'Priya Natarajan', 90]] as [$prefix, $number, $person, $daysAgo]) {
            Locker::whereBelongsTo($prefix === 'B' ? $changing : $office, 'bank')->where('number', $number)
                ->update(['user_id' => $people[$person]->id, 'assigned_on' => today()->subDays($daysAgo)]);
        }
        Locker::whereBelongsTo($changing, 'bank')->where('number', 7)->update(['out_of_order' => true, 'note' => 'Lock jammed; locksmith booked']);
    }

    /**
     * Walkaround checks on the vehicles in use: mostly fine, one with a
     * defect still safe to drive.
     */
    private function seedVehicleChecks($people): void
    {
        $drivers = [$people['Tom Achebe'], $people['Sam Okafor'], $people['Derek Lamar']];
        foreach (Vehicle::where('status', 'active')->orderBy('id')->get() as $index => $vehicle) {
            foreach ([6, 3, 1] as $daysAgo) {
                $defect = $index === 0 && $daysAgo === 1;
                $vehicle->checks()->create([
                    'user_id' => ($vehicle->user_id !== null ? $vehicle->driver : $drivers[($index + $daysAgo) % 3])->id,
                    'checked_at' => now()->subDays($daysAgo)->setTime(7, 40),
                    'defects' => $defect ? ['wipers'] : [],
                    'note' => $defect ? 'Screenwash empty; topped up from the store but the nearside blade is split.' : null,
                    'safe_to_drive' => true,
                ]);
            }
        }
    }

    /**
     * Five areas on the cleaning schedule, signed off over the last week;
     * the warehouse toilets are overdue and the server room was never done.
     */
    private function seedCleaning($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $areas = collect([
            ['Canteen', 'Building C', 'daily', 'Wipe tables, empty bins, mop the floor.', 0],
            ['Ground floor toilets', 'Building C', 'daily', 'Restock paper and soap, clean basins.', 0],
            ['Warehouse toilets', 'Warehouse B', 'daily', null, 3],
            ['Reception', 'Building C', 'weekly', 'Vacuum, dust the desk and chairs.', 4],
            ['Server room', 'Building C', 'monthly', 'Dust only; no liquids near the racks.', null],
        ])->map(fn (array $area): array => [CleaningArea::create(['name' => $area[0], 'building_id' => $building($area[1]), 'frequency' => $area[2], 'instructions' => $area[3]]), $area[4]]);

        foreach ($areas as [$area, $daysAgo]) {
            if ($daysAgo === null) {
                continue;
            }
            foreach (range($daysAgo + 2, $daysAgo) as $day) {
                CleaningLog::create(['cleaning_area_id' => $area->id, 'cleaned_at' => today()->subDays($day)->setTime(7, 30), 'user_id' => $people['Sam Okafor']->id,
                    'note' => $day === $daysAgo && $area->name === 'Canteen' ? 'Bins were overflowing; asked for an extra one.' : null]);
            }
        }
    }

    /**
     * The last few shift handovers: one follow-up still open, one resolved,
     * and the latest note not read yet.
     */
    private function seedHandover($people): void
    {
        $notes = [
            ['late', 3, 21, 'Tom Achebe', "Quiet evening. Two late deliveries booked in for the morning.\nYard lights on the north side flickering.", 'North yard lights flickering', 'Sam Okafor'],
            ['night', 2, 5, 'Derek Lamar', 'Two alarm activations from the loading bay sensor, both false. Patrols done on time.', null, null],
            ['early', 1, 13, 'Sam Okafor', 'Busy morning in goods in. Chiller in the canteen tripped twice; reset both times.', 'Canteen chiller keeps tripping, engineer needed', null],
            ['late', 0, 21, 'Tom Achebe', 'Everything handed back. Spare keys K-14 still out with the cleaners.', null, null],
        ];
        foreach ($notes as [$shift, $daysAgo, $hour, $author, $body, $followUp, $resolver]) {
            $written = today()->subDays($daysAgo)->setTime($hour, 45);
            HandoverNote::create([
                'shift' => $shift, 'user_id' => $people[$author]->id, 'written_at' => $written, 'body' => $body, 'follow_up' => $followUp,
                'acknowledged_by_id' => $daysAgo > 0 ? $people['Helena Brandt']->id : null, 'acknowledged_at' => $daysAgo > 0 ? $written->copy()->addMinutes(25) : null,
                'resolved_by_id' => $resolver ? $people[$resolver]->id : null, 'resolved_at' => $resolver ? $written->copy()->addDay() : null,
            ]);
        }
    }

    /**
     * Four ideas in the suggestion box with votes: one anonymous, one planned
     * with an answer, and one done.
     */
    private function seedSuggestions($people): void
    {
        $ideas = [
            ['Covered bike shelter by the gatehouse', 'Bikes get soaked every time it rains, and a few people would cycle in if there was somewhere dry.', 'Priya Natarajan', 'planned', 'Quote booked with the groundworks contractor for January.', 5],
            ['Better coffee in the canteen', 'The machine coffee is awful. A bean-to-cup machine would pay for itself.', null, 'new', null, 4],
            ['Shared van booking calendar', 'Pool vans are double booked most weeks. A simple calendar would fix it.', 'Tom Achebe', 'reviewing', null, 3],
            ['Hand dryers in the warehouse toilets', 'Paper towels run out on the late shift.', 'Sam Okafor', 'done', 'Fitted on 2 December.', 2],
        ];
        $voters = collect($people)->values();
        foreach ($ideas as $i => [$title, $body, $author, $status, $response, $votes]) {
            $suggestion = Suggestion::create([
                'title' => $title, 'body' => $body, 'user_id' => $author ? $people[$author]->id : null, 'status' => $status, 'response' => $response,
                'responded_by_id' => $status === 'new' ? null : $people['Helena Brandt']->id, 'responded_at' => $status === 'new' ? null : now()->subDays(2),
            ]);
            $suggestion->forceFill(['created_at' => now()->subDays(20 - $i * 4)])->save();
            $suggestion->voters()->attach($voters->take($votes)->pluck('id')->all());
        }
    }

    /**
     * The reception petty cash tin: a few spends (one missing its receipt), a
     * top-up and a count that came up 50p short.
     */
    private function seedPettyCash($people): void
    {
        $priya = $people['Priya Natarajan'];
        $tin = PettyCashTin::create(['name' => 'Reception tin', 'float_cents' => 15000, 'holder_id' => $priya->id]);
        $entries = [
            ['top_up', 15000, null, 'Opening float', 21],
            ['spend', 1240, null, 'Milk and tea bags', 18],
            ['spend', 875, null, 'Postage for returned parcel', 12],
            ['spend', 2399, null, 'Replacement kettle', 9],
            ['count', 10436, -50, 'Weekly count', 7],
            ['top_up', 4564, null, 'Back up to the float', 7],
            ['spend', 460, null, 'Batteries for the visitor sign-in tablet', 3],
        ];
        foreach ($entries as [$kind, $cents, $difference, $description, $daysAgo]) {
            $tin->entries()->create(['kind' => $kind, 'amount_cents' => $cents, 'difference_cents' => $difference, 'description' => $description, 'entry_on' => today()->subDays($daysAgo), 'user_id' => $priya->id]);
        }
    }

    /**
     * Five water outlets: one hot tap running cool, one little-used shower
     * overdue a flush, and the rest in order.
     */
    private function seedWaterHygiene($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $outlets = [
            ['Canteen sink (hot)', 'Building C', 'hot', false, [[3, 55.2]], []],
            ['Canteen sink (cold)', 'Building C', 'cold', false, [[3, 14.8]], []],
            ['Ground floor toilets basin (hot)', 'Building C', 'hot', false, [[3, 47.5]], []],
            ['Warehouse shower', 'Warehouse B', 'hot', true, [[10, 52.0]], [10, 17]],
            ['Plant room eyewash', 'Warehouse B', 'cold', true, [[10, 13.1]], [3, 10]],
        ];
        foreach ($outlets as [$name, $buildingName, $supply, $littleUsed, $readings, $flushes]) {
            $outlet = WaterOutlet::create(['name' => $name, 'building_id' => $building($buildingName), 'supply' => $supply, 'little_used' => $littleUsed]);
            foreach ($readings as [$daysAgo, $temperature]) {
                $outlet->checks()->create(['kind' => 'temperature', 'temperature' => $temperature, 'checked_at' => today()->subDays($daysAgo)->setTime(8, 15), 'user_id' => $people['Sam Okafor']->id]);
            }
            foreach ($flushes as $daysAgo) {
                $outlet->checks()->create(['kind' => 'flush', 'checked_at' => today()->subDays($daysAgo)->setTime(8, 0), 'user_id' => $people['Sam Okafor']->id]);
            }
        }
    }

    /**
     * Site inductions: most staff current, one expiring soon, and contractors
     * including one whose induction has run out.
     */
    private function seedInductions($people): void
    {
        $helena = $people['Helena Brandt']->id;
        $staff = [['Sam Okafor', 40], ['Tom Achebe', 120], ['Priya Natarajan', 345], ['Derek Lamar', 200]];
        foreach ($staff as [$name, $daysAgo]) {
            $on = today()->subDays($daysAgo);
            SiteInduction::create(['user_id' => $people[$name]->id, 'inducted_on' => $on, 'expires_on' => $on->copy()->addMonths(SiteInduction::VALID_MONTHS), 'inducted_by_id' => $helena]);
        }
        $contractors = [['Jo Price', 'Sparks Electrical', 30, 'Includes working at height'], ['Marek Nowak', 'Northgate Roofing', 380, null], ['Ellie Shaw', 'CleanCo', 90, null]];
        foreach ($contractors as [$name, $company, $daysAgo, $note]) {
            $on = today()->subDays($daysAgo);
            SiteInduction::create(['contractor_name' => $name, 'company' => $company, 'inducted_on' => $on, 'expires_on' => $on->copy()->addMonths(SiteInduction::VALID_MONTHS), 'inducted_by_id' => $helena, 'note' => $note]);
        }
    }

    /**
     * The standard new starter list, and Sam's checklist part way through.
     */
    private function seedOnboarding($people): void
    {
        $tasks = ['Send the welcome email and first-day details', 'Create accounts and email address', 'Order a laptop and phone', 'Issue an ID badge and door access', 'Book the site induction', 'Issue PPE', 'Assign a locker', 'Walk round the site with their manager', 'Book mandatory training', 'Check in at the end of the first month'];
        foreach ($tasks as $position => $title) {
            OnboardingTask::create(['title' => $title, 'position' => $position]);
        }

        $helena = $people['Helena Brandt'];
        $checklist = OnboardingChecklist::create(['user_id' => $people['Sam Okafor']->id, 'starts_on' => today()->subDays(3), 'created_by_id' => $helena->id]);
        foreach ($tasks as $position => $title) {
            $done = $position < 6 && $position !== 2;
            $checklist->items()->create(['title' => $title, 'position' => $position, 'done_by_id' => $done ? $helena->id : null, 'done_at' => $done ? today()->subDays(6 - $position)->setTime(10, 0) : null]);
        }
    }

    /**
     * The standard leaver list, and Derek's checklist for his last day next
     * week.
     */
    private function seedLeavers($people): void
    {
        $tasks = ['Agree the last day and confirm it in writing', 'Hand over open work and tickets', 'Book an exit interview', 'Collect keys, badge and fobs', 'Collect equipment, laptop and phone', 'Empty and free the locker', 'End the parking permit', 'Close accounts and forward email', 'Send final pay details to payroll', 'Remove from the on-call rota and rotas'];
        foreach ($tasks as $position => $title) {
            LeaverTask::create(['title' => $title, 'position' => $position]);
        }

        $helena = $people['Helena Brandt'];
        $checklist = LeaverChecklist::create(['user_id' => $people['Derek Lamar']->id, 'leaves_on' => today()->addDays(9), 'created_by_id' => $helena->id]);
        foreach ($tasks as $position => $title) {
            $done = $position < 3;
            $checklist->items()->create(['title' => $title, 'position' => $position, 'done_by_id' => $done ? $helena->id : null, 'done_at' => $done ? today()->subDays(3 - $position)->setTime(11, 0) : null]);
        }
    }

    /**
     * Measuring equipment that needs calibrating: a torque wrench in date, a
     * gas detector due within the month, and a sound level meter overdue.
     */
    private function seedCalibrations($people): void
    {
        $warehouse = Building::where('name', 'Warehouse B')->value('id');
        $items = [
            ['FV-0301', 'Torque wrench 40–200 Nm', 'tools', 12, 150, 'TW-88213', 'Midland Calibration Ltd'],
            ['FV-0302', 'Four-gas detector', 'safety', 6, 165, 'GD-10457', 'SafeAir Services'],
            ['FV-0303', 'Sound level meter', 'safety', 12, 380, 'SL-2201', 'Midland Calibration Ltd'],
        ];
        foreach ($items as [$tag, $name, $category, $months, $daysAgo, $certificate, $by]) {
            $equipment = Equipment::create(['asset_tag' => $tag, 'name' => $name, 'category' => $category, 'status' => 'in_use', 'building_id' => $warehouse, 'calibration_every_months' => $months]);
            $on = today()->subDays($daysAgo);
            EquipmentCalibration::create(['equipment_id' => $equipment->id, 'calibrated_on' => $on, 'next_due_on' => $on->copy()->addMonths($months), 'passed' => true,
                'certificate_number' => $certificate, 'calibrated_by' => $by, 'recorded_by_id' => $people['Sam Okafor']->id]);
        }
    }

    /**
     * Tom working alone in the gatehouse tonight, overdue a check-in, and an
     * earlier session that finished normally.
     */
    private function seedLoneWorking($people): void
    {
        LoneWorkSession::create(['user_id' => $people['Tom Achebe']->id, 'location' => 'Gatehouse', 'activity' => 'Night security cover', 'phone' => '07700 900412', 'check_every_minutes' => 60,
            'started_at' => now()->subHours(3), 'expected_end_at' => now()->addHours(5), 'last_check_in_at' => now()->subMinutes(75)]);
        LoneWorkSession::create(['user_id' => $people['Sam Okafor']->id, 'location' => 'Plant room, Building C', 'activity' => 'Filter change on AHU 2', 'check_every_minutes' => 30,
            'started_at' => now()->subDay()->setTime(17, 0), 'expected_end_at' => now()->subDay()->setTime(19, 0), 'last_check_in_at' => now()->subDay()->setTime(18, 30),
            'ended_at' => now()->subDay()->setTime(18, 52), 'ended_by_id' => $people['Sam Okafor']->id]);
    }

    /**
     * The on-call rota: last week, this week and the next few, with one gap.
     */
    private function seedOnCall($people): void
    {
        $monday = OnCallWeek::mondayOf(today());
        $rota = [-1 => ['Sam Okafor', '07700 900123'], 0 => ['Tom Achebe', '07700 900412'], 1 => ['Alex Morgan', '07700 900301'], 2 => ['Sam Okafor', '07700 900123'], 4 => ['Derek Lamar', '07700 900556']];
        foreach ($rota as $offset => [$name, $phone]) {
            OnCallWeek::create(['week_starting' => $monday->copy()->addWeeks($offset), 'user_id' => $people[$name]->id, 'phone' => $phone]);
        }
    }

    /**
     * A few thank-yous between colleagues this month.
     */
    private function seedThanks($people): void
    {
        $thanks = [
            ['Priya Natarajan', 'Sam Okafor', 'extra_mile', 'Came in at 6am to get the dock door working before the Dunmore delivery.', 6],
            ['Tom Achebe', 'Sam Okafor', 'safety', 'Spotted the loose racking in aisle 4 and taped it off straight away.', 4],
            ['Alex Morgan', 'Priya Natarajan', 'customers', 'Talked a very unhappy customer round and sorted the missing pallet.', 3],
            ['Helena Brandt', 'Tom Achebe', 'teamwork', 'Covered the late shift at no notice when Derek was ill.', 1],
        ];
        foreach ($thanks as [$from, $to, $value, $message, $daysAgo]) {
            $item = Thanks::create(['from_id' => $people[$from]->id, 'to_id' => $people[$to]->id, 'value' => $value, 'message' => $message]);
            $item->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }
    }

    /**
     * Emergency contacts for most of the team; Derek hasn't given any yet.
     */
    private function seedEmergencyContacts($people): void
    {
        $contacts = [
            'Alex Morgan' => [['Jamie Morgan', 'Partner', '07700 900701']],
            'Priya Natarajan' => [['Ravi Natarajan', 'Husband', '07700 900702'], ['Lakshmi Iyer', 'Mum', '01632 960703']],
            'Tom Achebe' => [['Grace Achebe', 'Sister', '07700 900704']],
            'Helena Brandt' => [['Markus Brandt', 'Husband', '07700 900705']],
            'Sam Okafor' => [['Ada Okafor', 'Wife', '07700 900706']],
        ];
        foreach ($contacts as $person => $list) {
            foreach ($list as $index => [$name, $relationship, $phone]) {
                EmergencyContact::create(['user_id' => $people[$person]->id, 'position' => $index + 1, 'name' => $name, 'relationship' => $relationship, 'phone' => $phone]);
            }
        }
    }

    /**
     * Hot desks on the first floor of Building C, with a few booked this week.
     */
    private function seedDesks($people): void
    {
        $buildingC = Building::where('name', 'Building C')->value('id');
        $desks = collect([
            ['C1-01', 'First floor, by the windows', 'Two monitors'],
            ['C1-02', 'First floor, by the windows', 'Two monitors'],
            ['C1-03', 'First floor, middle', 'Standing desk'],
            ['C1-04', 'First floor, middle', null],
            ['C1-05', 'First floor, by the kitchen', null],
            ['C1-06', 'First floor, by the kitchen', 'Docking station'],
        ])->mapWithKeys(fn (array $desk): array => [$desk[0] => Desk::create(['code' => $desk[0], 'building_id' => $buildingC, 'area' => $desk[1], 'features' => $desk[2]])]);
        $desks['C1-06']->update(['out_of_use' => true]);

        $nextWeekday = fn (int $after): Carbon => collect(range($after, $after + 6))->map(fn (int $days): Carbon => today()->addDays($days))->first(fn (Carbon $day): bool => $day->isWeekday());
        foreach ([['C1-01', 'Priya Natarajan', 0], ['C1-03', 'Helena Brandt', 0], ['C1-02', 'Alex Morgan', 1], ['C1-01', 'Priya Natarajan', 3]] as [$code, $person, $after]) {
            DeskBooking::create(['desk_id' => $desks[$code]->id, 'user_id' => $people[$person]->id, 'booked_on' => $nextWeekday($after)]);
        }
    }

    /**
     * Six months of fill-ups for the two diesel vans, about every ten days.
     */
    private function seedFuel($people): void
    {
        foreach ([['LK70PRN', 'Tom Achebe', 53110, 31.5], ['YD68TRG', 'Sam Okafor', 96015, 38.0]] as [$registration, $driver, $odometer, $mpg]) {
            $vehicle = Vehicle::where('registration', $registration)->sole();
            foreach (range(0, 17) as $step) {
                $daysAgo = 3 + $step * 10;
                $miles = 380 + ($step * 37) % 90;
                $litres = round($miles / $mpg * FuelFillUp::LITRES_PER_GALLON, 2);
                $vehicle->fillUps()->create([
                    'user_id' => $people[$driver]->id, 'filled_on' => today()->subDays($daysAgo), 'litres' => $litres,
                    'cost_cents' => (int) round($litres * (142 + $step % 5)), 'odometer' => $odometer - $step * 410, 'full_tank' => $step % 6 !== 4,
                ]);
            }
        }
    }

    /**
     * A few supply requests: some waiting for stores, some already dealt with.
     */
    private function seedSupplyRequests($people): void
    {
        // [who, item, how many, note, status, handled by, response, hours ago]
        $requests = [
            ['Priya Natarajan', 'A4 printer paper (reams)', 5, 'For the planning office', 'waiting', null, null, 50],
            ['Helena Brandt', 'Whiteboard markers', 2, null, 'waiting', null, null, 6],
            ['Derek Lamar', 'Visitor lanyards', 50, 'Running low at the gatehouse', 'waiting', null, null, 2],
            ['Tom Achebe', 'Hi-vis vest, size L', 1, null, 'fulfilled', 'Sam Okafor', null, 30],
            ['Alex Morgan', 'Ergonomic chair', 1, null, 'declined', 'Sam Okafor', 'Ask facilities for a workstation assessment first', 75],
        ];
        foreach ($requests as [$who, $item, $quantity, $note, $status, $handledBy, $response, $hoursAgo]) {
            $request = SupplyRequest::create([
                'user_id' => $people[$who]->id, 'item' => $item, 'quantity' => $quantity, 'note' => $note, 'status' => $status,
                'handled_by_id' => $handledBy ? $people[$handledBy]->id : null, 'handled_at' => $handledBy ? now()->subHours($hoursAgo - 4) : null, 'response' => $response,
            ]);
            $request->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();
        }
    }

    /**
     * Monthly pest contractor visits and a couple of open sightings.
     */
    private function seedPestControl($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        foreach ([[84, 'No activity. Bait boxes checked.'], [56, 'Droppings in Warehouse B loading bay; extra bait boxes laid.'], [28, 'No further activity in the loading bay.']] as [$daysAgo, $findings]) {
            $visit = PestVisit::create([
                'visited_on' => today()->subDays($daysAgo), 'contractor' => 'Northgate Pest Services', 'findings' => $findings,
                'next_visit_on' => today()->subDays($daysAgo - 28), 'user_id' => $people['Alex Morgan']->id,
            ]);
            if ($daysAgo === 56) {
                PestSighting::create([
                    'building_id' => $building('Warehouse B'), 'location' => 'Loading bay', 'pest' => 'rodents', 'note' => 'Droppings by the pallet stack',
                    'reported_by_id' => $people['Tom Achebe']->id, 'resolved_at' => today()->subDays(56)->setTime(11, 0), 'resolved_by_id' => $people['Alex Morgan']->id,
                    'resolution' => 'Dealt with on the visit', 'pest_visit_id' => $visit->id,
                ])->forceFill(['created_at' => today()->subDays(58)->setTime(8, 20)])->save();
            }
        }

        PestSighting::create(['building_id' => $building('Building C'), 'location' => 'Canteen, behind the drinks fridge', 'pest' => 'insects', 'note' => 'A few cockroaches when the lights went on', 'reported_by_id' => $people['Helena Brandt']->id])
            ->forceFill(['created_at' => now()->subDays(2)])->save();
        PestSighting::create(['location' => 'Gatehouse roof', 'pest' => 'birds', 'note' => 'Pigeons nesting above the barrier', 'reported_by_id' => $people['Derek Lamar']->id])
            ->forceFill(['created_at' => now()->subHours(5)])->save();
    }

    /**
     * Two weekly safety meetings and a supplier review, with their actions.
     */
    private function seedMeetings($people): void
    {
        // [title, days ago, author, attendees, notes, actions: [description, owner, due in days, done]]
        $meetings = [
            ['Weekly safety meeting', 9, 'Alex Morgan', ['Alex Morgan', 'Priya Natarajan', 'Tom Achebe', 'Derek Lamar'], "Near miss in aisle 4 reviewed: racking upright damaged by a forklift.\nFire drill went well; the gatehouse roll call took too long.", [
                ['Re-anchor the damaged racking upright in aisle 4', 'Tom Achebe', -2, true],
                ['Print a new roll-call list for the gatehouse', 'Derek Lamar', -3, false],
            ]],
            ['Supplier review: Nordic Fixings', 6, 'Priya Natarajan', ['Priya Natarajan', 'Sam Okafor'], 'Two late deliveries in November. Prices held for next year.', [
                ['Ask Nordic Fixings for a delivery plan for January', 'Priya Natarajan', 5, false],
            ]],
            ['Weekly safety meeting', 2, 'Alex Morgan', ['Alex Morgan', 'Priya Natarajan', 'Helena Brandt'], 'Pigeons nesting above the gatehouse barrier. Winter gritting starts this week.', [
                ['Get a quote for bird netting at the gatehouse', 'Alex Morgan', 7, false],
                ['Check the grit bins are full', 'Sam Okafor', 1, true],
            ]],
        ];
        foreach ($meetings as [$title, $daysAgo, $author, $attendees, $notes, $actions]) {
            $meeting = Meeting::create(['title' => $title, 'held_on' => today()->subDays($daysAgo), 'notes' => $notes, 'user_id' => $people[$author]->id]);
            $meeting->attendees()->sync(collect($attendees)->map(fn (string $name): int => $people[$name]->id)->all());
            foreach ($actions as [$description, $owner, $dueIn, $done]) {
                $meeting->actions()->create([
                    'description' => $description, 'owner_id' => $people[$owner]->id, 'due_on' => today()->addDays($dueIn),
                    'done_at' => $done ? now()->subDay() : null, 'done_by_id' => $done ? $people[$owner]->id : null,
                ]);
            }
        }
    }

    /**
     * A few months of toolbox talks on the warehouse floor.
     */
    private function seedToolboxTalks($people): void
    {
        // [topic, days ago, given by, where, attendees, key points]
        $talks = [
            ['Manual handling: team lifts', 70, 'Alex Morgan', 'Warehouse B', ['Tom Achebe', 'Sam Okafor', 'Derek Lamar'], 'Plan the lift, get help for anything over 25 kg, keep it close.'],
            ['Forklift pedestrian zones', 42, 'Priya Natarajan', 'Goods in', ['Tom Achebe', 'Sam Okafor'], 'Stay in the walkways; make eye contact with drivers before crossing.'],
            ['Working at height on the mezzanine', 21, 'Alex Morgan', 'Mezzanine', ['Tom Achebe', 'Sam Okafor', 'Helena Brandt'], null],
            ['Winter: slips, trips and gritting', 3, 'Alex Morgan', 'Gatehouse', ['Derek Lamar', 'Sam Okafor', 'Tom Achebe', 'Priya Natarajan'], 'Grit bins by each door. Report ice on the yard straight away.'],
        ];
        foreach ($talks as [$topic, $daysAgo, $givenBy, $where, $attendees, $notes]) {
            $talk = ToolboxTalk::create([
                'topic' => $topic, 'given_on' => today()->subDays($daysAgo), 'given_by_id' => $people[$givenBy]->id,
                'location' => $where, 'notes' => $notes, 'user_id' => $people[$givenBy]->id,
            ]);
            $talk->attendees()->sync(collect($attendees)->map(fn (string $name): int => $people[$name]->id)->all());
        }
    }

    /**
     * Three docks at Warehouse B with today's and tomorrow's slots.
     */
    private function seedDocks($people): void
    {
        $warehouseB = Building::where('name', 'Warehouse B')->value('id');
        $docks = collect(['Dock 1', 'Dock 2', 'Dock 3'])->mapWithKeys(fn (string $name): array => [$name => LoadingDock::create(['name' => $name, 'building_id' => $warehouseB])]);
        $docks['Dock 3']->update(['out_of_use' => true]);

        // [dock, day from today, from, to, kind, haulier, reference, booked by, arrived and left (minutes after the start)]
        $slots = [
            ['Dock 1', 0, '06:30', '07:30', 'delivery', 'Nordic Fixings', 'PO-0042', 'Priya Natarajan', [5, 50]],
            ['Dock 1', 0, '10:00', '11:00', 'delivery', 'Bracken Timber', 'PO-0045', 'Priya Natarajan', null],
            ['Dock 2', 0, '08:00', '09:30', 'collection', 'Swift Haulage', 'Job 1187', 'Sam Okafor', [-10, null]],
            ['Dock 2', 0, '13:00', '14:00', 'delivery', 'Kestrel Packaging', null, 'Sam Okafor', null],
            ['Dock 1', 1, '07:00', '08:00', 'delivery', 'Nordic Fixings', 'PO-0047', 'Priya Natarajan', null],
            ['Dock 2', 1, '09:00', '11:00', 'collection', 'Swift Haulage', 'Job 1192', 'Sam Okafor', null],
        ];
        foreach ($slots as [$dock, $inDays, $from, $to, $kind, $haulier, $reference, $bookedBy, $times]) {
            $startsAt = today()->addDays($inDays)->setTimeFromTimeString($from);
            $docks[$dock]->bookings()->create([
                'kind' => $kind, 'haulier' => $haulier, 'reference' => $reference, 'user_id' => $people[$bookedBy]->id,
                'starts_at' => $startsAt, 'ends_at' => today()->addDays($inDays)->setTimeFromTimeString($to),
                'arrived_at' => $times ? $startsAt->copy()->addMinutes($times[0]) : null,
                'departed_at' => $times && $times[1] !== null ? $startsAt->copy()->addMinutes($times[1]) : null,
            ]);
        }
    }

    /**
     * A PAT register: most appliances in date, one failed, a couple due.
     */
    private function seedPat($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [code, appliance, building, where, retest months, tests: [days ago, passed, note]]
        $appliances = [
            ['PAT-0001', 'Kettle', 'Building C', 'Canteen', 12, [[300, true, null]]],
            ['PAT-0002', 'Microwave', 'Building C', 'Canteen', 12, [[300, true, null]]],
            ['PAT-0003', 'Fan heater', 'Gatehouse', 'Gatehouse office', 12, [[375, true, null], [10, false, 'Thermal cut-out not working']]],
            ['PAT-0004', 'Extension lead, 4 way', 'Warehouse B', 'Goods in desk', 6, [[170, true, null]]],
            ['PAT-0005', 'Label printer', 'Warehouse B', 'Goods in desk', 24, [[200, true, null]]],
            ['PAT-0006', 'Floor scrubber charger', 'Warehouse B', 'Charging bay', 12, [[380, true, null]]],
            ['PAT-0007', 'Desk fan', 'Building C', 'Planning office', 12, []],
        ];
        foreach ($appliances as [$code, $description, $buildingName, $where, $months, $tests]) {
            $appliance = PatAppliance::create(['asset_code' => $code, 'description' => $description, 'building_id' => $building($buildingName), 'location' => $where, 'retest_months' => $months]);
            foreach ($tests as [$daysAgo, $passed, $note]) {
                $appliance->tests()->create(['tested_on' => today()->subDays($daysAgo), 'passed' => $passed, 'tested_by' => 'Sparks Electrical Ltd', 'note' => $note, 'user_id' => $people['Alex Morgan']->id]);
            }
        }
    }

    /**
     * DSE assessments for the office staff: one awaiting review, one reviewed,
     * one out of date.
     */
    private function seedDseAssessments($people): void
    {
        // [who, days ago, issues, comments, review note, reviewed by]
        $assessments = [
            ['Priya Natarajan', 4, ['chair', 'feet'], 'The chair height lever is broken and my feet don’t reach the floor.', null, null],
            ['Helena Brandt', 60, ['glare'], 'Sun on the screen in the afternoons.', 'Blinds fitted in the planning office.', 'Alex Morgan'],
            ['Alex Morgan', 120, [], null, null, null],
            ['Sam Okafor', 400, [], null, null, null],
        ];
        foreach ($assessments as [$who, $daysAgo, $issues, $comments, $reviewNote, $reviewedBy]) {
            DseAssessment::create([
                'user_id' => $people[$who]->id, 'completed_on' => today()->subDays($daysAgo), 'issues' => $issues, 'issue_count' => count($issues), 'comments' => $comments,
                'review_note' => $reviewNote, 'reviewed_by_id' => $reviewedBy ? $people[$reviewedBy]->id : null, 'reviewed_at' => $reviewedBy ? now()->subDays($daysAgo - 3) : null,
            ]);
        }
    }

    /**
     * Today's in/out board and a couple of entries for later in the week.
     */
    private function seedWhereabouts($people): void
    {
        // [who, days from today, status, note]
        $entries = [
            ['Alex Morgan', 0, 'office', null],
            ['Priya Natarajan', 0, 'home', 'On Teams all day'],
            ['Tom Achebe', 0, 'site', 'Warehouse B until 2pm'],
            ['Derek Lamar', 0, 'office', 'Gatehouse'],
            ['Sam Okafor', 0, 'out', 'Dentist, back at 11'],
            ['Priya Natarajan', 1, 'office', null],
            ['Alex Morgan', 2, 'home', null],
        ];
        foreach ($entries as [$who, $inDays, $status, $note]) {
            Whereabouts::create(['user_id' => $people[$who]->id, 'on_date' => today()->addDays($inDays), 'status' => $status, 'note' => $note]);
        }
    }

    /**
     * Bookings of the pool Nissan Leaf over the next few days.
     */
    private function seedPoolVehicleBookings($people): void
    {
        $leaf = Vehicle::pool()->where('registration', 'HN19DEX')->first();
        if (! $leaf) {
            return;
        }
        foreach ([['Priya Natarajan', 0, 9, 0, 13, 'Supplier visit at Bracken Timber'], ['Helena Brandt', 0, 14, 0, 17, 'Bank and post office'], ['Alex Morgan', 2, 8, 3, 12, 'Site survey, overnight in Leeds']] as [$who, $fromDay, $fromHour, $toDay, $toHour, $purpose]) {
            VehicleBooking::create([
                'vehicle_id' => $leaf->id, 'user_id' => $people[$who]->id, 'purpose' => $purpose,
                'starts_at' => today()->addDays($fromDay)->setTime($fromHour, 0), 'ends_at' => today()->addDays($toDay)->setTime($toHour, 0),
            ]);
        }
    }

    /**
     * A spell of sick leave with its return-to-work interview held. Priya's
     * sick leave from the leave seed is still waiting for one.
     */
    private function seedReturnToWork($people): void
    {
        $leave = LeaveRequest::create([
            'user_id' => $people['Derek Lamar']->id, 'type' => 'sick', 'starts_on' => today()->subDays(24), 'ends_on' => today()->subDays(22),
            'days' => 3, 'reason' => 'Flu', 'status' => 'approved', 'decided_by_id' => $people['Alex Morgan']->id, 'decided_at' => now()->subDays(24),
        ]);
        $leave->returnToWorkInterview()->create([
            'interviewer_id' => $people['Alex Morgan']->id, 'held_on' => today()->subDays(21), 'fit_for_work' => true,
            'notes' => 'Feeling much better. No adjustments needed.',
        ]);
    }

    /**
     * The asbestos register: a few presumed and sampled materials, one of
     * them found damaged at its last inspection.
     */
    private function seedAsbestos($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, material, building, where, identified, risk, every, months on register, inspections: [months ago, condition, note]]
        $items = [
            ['ACM-001', 'Vinyl floor tiles', 'Building C', 'Ground floor canteen', 'presumed', 'low', 12, 30, [[11, 'good', null]]],
            ['ACM-002', 'Pipe lagging', 'Power house', 'Plant room, north wall', 'confirmed', 'high', 6, 30, [[12, 'fair', null], [6, 'fair', null], [0, 'damaged', 'Lagging torn by the valve; area taped off, contractor booked.']]],
            ['ACM-003', 'Textured ceiling coating', 'Gatehouse', 'Office ceiling', 'presumed', 'low', 12, 26, [[12, 'good', null]]],
            ['ACM-004', 'Cement roof sheets', 'Workshop', 'Roof and gutters', 'confirmed', 'medium', 12, 40, [[25, 'good', null], [13, 'fair', 'Some weathering on the south side.']]],
        ];
        foreach ($items as [$reference, $material, $in, $where, $identified, $risk, $every, $monthsOn, $inspections]) {
            $item = AsbestosItem::create(['reference' => $reference, 'material' => $material, 'building_id' => $building($in), 'location' => $where, 'identified' => $identified, 'condition' => $inspections[0][1], 'risk' => $risk, 'reinspect_months' => $every, 'action' => $risk === 'low' ? 'Manage in place, labelled' : 'Manage in place, labelled; no work without a permit']);
            $item->forceFill(['created_at' => now()->subMonths($monthsOn)])->save();
            foreach ($inspections as [$monthsAgo, $condition, $note]) {
                $item->inspections()->create(['inspected_on' => today()->subMonths($monthsAgo)->subDays(3), 'condition' => $condition, 'inspected_by' => 'Northgate Surveys', 'note' => $note, 'user_id' => $people['Alex Morgan']->id]);
            }
        }
    }

    /**
     * Canteen and first aid fridges with two weeks of readings; one freezer
     * read warm this morning, and the medicine fridge hasn't been read today.
     */
    private function seedFridges($people): void
    {
        $canteen = Building::where('name', 'Building C')->value('id');
        $fridges = [
            Fridge::create(['name' => 'Canteen fridge 1', 'kind' => 'fridge', 'building_id' => $canteen, 'location' => 'Canteen kitchen', 'min_c' => 0, 'max_c' => 5]),
            Fridge::create(['name' => 'Canteen fridge 2', 'kind' => 'fridge', 'building_id' => $canteen, 'location' => 'Canteen kitchen', 'min_c' => 0, 'max_c' => 5]),
            Fridge::create(['name' => 'Canteen freezer', 'kind' => 'freezer', 'building_id' => $canteen, 'location' => 'Canteen store', 'min_c' => -25, 'max_c' => -18]),
            Fridge::create(['name' => 'First aid medicine fridge', 'kind' => 'medical', 'building_id' => $canteen, 'location' => 'First aid room', 'min_c' => 2, 'max_c' => 8]),
        ];
        foreach (range(14, 0) as $daysAgo) {
            foreach ($fridges as $index => $fridge) {
                if ($daysAgo === 0 && $fridge->kind === 'medical') {
                    continue;
                }
                $temperature = match ($fridge->kind) {
                    'freezer' => $daysAgo === 0 ? -14.5 : -20 + ($daysAgo % 3) * 0.5,
                    'medical' => 4 + ($daysAgo % 4) * 0.5,
                    default => 2.5 + (($daysAgo + $index) % 4) * 0.5,
                };
                $fridge->readings()->create([
                    'taken_at' => today()->subDays($daysAgo)->setTime(8, 10 + $index * 3), 'temperature_c' => $temperature, 'in_range' => $fridge->isInRange($temperature),
                    'action' => $fridge->isInRange($temperature) ? null : 'Door not shut properly; closed it, moved stock to the other freezer and asked maintenance to check the seal.',
                    'user_id' => $people[$daysAgo % 2 ? 'Tom Achebe' : 'Sam Okafor']->id,
                ]);
            }
        }
    }

    /**
     * This winter's gritting so far: the usual areas, a salt delivery and a
     * handful of frosty mornings.
     */
    private function seedGritting($people): void
    {
        foreach (['Main gate path', 'Staff car park', 'Visitor car park', 'Warehouse B loading yard', 'Building C steps and ramp'] as $position => $name) {
            GrittingArea::create(['name' => $name, 'position' => $position + 1]);
        }
        SaltDelivery::create(['delivered_on' => today()->subDays(50), 'kg' => 2000, 'supplier' => 'Northern Salt Supplies', 'user_id' => $people['Alex Morgan']->id]);
        // [days ago, hour, kg, air °C, areas (all when null), note]
        $runs = [[21, 6, 220, -1.5, null, null], [12, 5, 260, -3.0, null, 'Hard frost forecast'], [11, 6, 120, -1.0, ['Main gate path', 'Building C steps and ramp'], null], [3, 5, 300, -4.5, null, 'Snow overnight; second pass on the steps at 8'], [1, 6, 240, -2.0, null, null]];
        foreach ($runs as [$daysAgo, $hour, $kg, $air, $areas, $note]) {
            GrittingRun::create([
                'done_at' => today()->subDays($daysAgo)->setTime($hour, 30), 'areas' => $areas ?? GrittingArea::orderBy('position')->pluck('name')->all(),
                'salt_kg' => $kg, 'air_temp_c' => $air, 'note' => $note, 'user_id' => $people['Sam Okafor']->id,
            ]);
        }
    }

    /**
     * Six weeks of pulse answers, a dip three weeks ago, and this week's
     * started by a few people (not Alex, who can still answer).
     */
    private function seedPulse($people): void
    {
        $week = PulseAnswer::currentWeek();
        // [weeks ago, scores, comments]
        $weeks = [
            [5, [4, 4, 3, 5, 4, 3, 4, 2], ['Good week, the new rota helps.']],
            [4, [4, 3, 4, 5, 4, 4, 3], []],
            [3, [2, 3, 2, 1, 3, 2, 4, 3, 2], ['Too much overtime with two people off.', 'Heating in Building C was off all Tuesday.', 'Felt rushed all week.']],
            [2, [3, 3, 4, 2, 3, 4, 3, 4], ['Better now the cover is sorted.']],
            [1, [4, 5, 4, 3, 4, 5, 4, 4, 3], ['Thanks for the pizza on Friday!', 'Quiet, got lots done.']],
            [0, [4, 3], []],
        ];
        foreach ($weeks as [$weeksAgo, $scores, $comments]) {
            foreach ($scores as $i => $score) {
                PulseAnswer::create(['week_start' => $week->subWeeks($weeksAgo), 'score' => $score, 'comment' => $comments[$i] ?? null]);
            }
        }
        foreach (['Sam Okafor', 'Priya Natarajan'] as $name) {
            PulseSubmission::create(['user_id' => $people[$name]->id, 'week_start' => $week]);
        }
    }

    /**
     * Lifting equipment: forklifts in date, a sling with defects to fix, a
     * hoist overdue, a pallet lift that failed and a new sling not yet examined.
     */
    private function seedLiftingEquipment($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, name, kind, building, where, swl kg, lifts people, months, [[days ago, result, defects, fix in days]]]
        $items = [
            ['LE-01', 'Counterbalance forklift FL-1', 'forklift', 'Warehouse B', 'Loading bay 1', 2500, false, 12, [[400, 'pass', null, null], [35, 'pass', null, null]]],
            ['LE-02', 'Reach truck FL-2', 'forklift', 'Warehouse B', 'Racking aisles', 1600, false, 12, [[340, 'pass', null, null]]],
            ['LE-03', 'Chain sling, 2 leg', 'accessory', 'Warehouse B', 'Sling rack', 2000, false, 6, [[20, 'defects', 'Hook safety latch worn on one leg', 10]]],
            ['LE-04', 'Electric chain hoist', 'hoist', 'Building C', 'Plant room', 1000, false, 12, [[390, 'pass', null, null]]],
            ['LE-05', 'Scissor lift', 'platform', 'Warehouse B', 'Charging bay', 230, true, 6, [[60, 'pass', null, null]]],
            ['LE-06', 'Goods lift', 'lift', 'Building C', 'Rear stairwell', 1500, false, 12, [[15, 'fail', 'Door interlock not working; lift isolated', null]]],
            ['LE-07', 'Round sling, 1 t', 'accessory', 'Warehouse B', 'Sling rack', 1000, false, 6, []],
        ];
        foreach ($items as [$reference, $name, $kind, $buildingName, $where, $swl, $liftsPeople, $months, $exams]) {
            $item = LiftingEquipment::create([
                'reference' => $reference, 'name' => $name, 'kind' => $kind, 'building_id' => $building($buildingName), 'location' => $where,
                'swl_kg' => $swl, 'lifts_people' => $liftsPeople, 'exam_months' => $months,
            ]);
            foreach ($exams as [$daysAgo, $result, $defects, $fixIn]) {
                $item->examinations()->create([
                    'examined_on' => today()->subDays($daysAgo), 'examiner' => 'Allied Lifting Inspections', 'result' => $result,
                    'defects' => $defects, 'fix_by' => $fixIn ? today()->subDays($daysAgo)->addDays($fixIn + 20) : null,
                    'report_ref' => 'ALI-'.(4100 + $daysAgo), 'user_id' => $people['Sam Okafor']->id,
                ]);
            }
        }
    }

    /**
     * Emergency lighting: monthly rounds kept up in Building C with one exit
     * sign that failed last week, Warehouse B a month behind, and a new
     * light in the workshop not yet tested.
     */
    private function seedEmergencyLighting($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, kind, building, where, days since last monthly, last result, note, days since annual]
        $lights = [
            ['EL-01', 'non_maintained', 'Building C', 'Ground floor, stair 1', 12, 'pass', null, 200],
            ['EL-02', 'non_maintained', 'Building C', 'First floor, stair 1', 12, 'pass', null, 200],
            ['EL-03', 'exit_sign', 'Building C', 'Main entrance', 8, 'fail', 'Battery not holding charge; sign dark within a minute', 200],
            ['EL-04', 'maintained', 'Warehouse B', 'Loading bay exit', 45, 'pass', null, 340],
            ['EL-05', 'non_maintained', 'Warehouse B', 'Racking aisle 3', 45, 'pass', null, 340],
            ['EL-06', 'exit_sign', 'Workshop', 'Fire exit, rear', null, null, null, null],
        ];
        foreach ($lights as [$reference, $kind, $buildingName, $where, $monthlyAgo, $result, $note, $annualAgo]) {
            $light = EmergencyLight::create(['reference' => $reference, 'kind' => $kind, 'building_id' => $building($buildingName), 'location' => $where]);
            if ($annualAgo !== null) {
                $light->tests()->create(['tested_on' => today()->subDays($annualAgo), 'kind' => 'annual', 'result' => 'pass', 'user_id' => $people['Sam Okafor']->id]);
            }
            if ($monthlyAgo !== null) {
                $light->tests()->create(['tested_on' => today()->subDays($monthlyAgo + 30), 'kind' => 'monthly', 'result' => 'pass', 'user_id' => $people['Sam Okafor']->id]);
                $light->tests()->create(['tested_on' => today()->subDays($monthlyAgo), 'kind' => 'monthly', 'result' => $result, 'notes' => $note, 'user_id' => $people['Sam Okafor']->id]);
            }
        }
    }

    /**
     * Fire doors: most in date, a stair door that failed (wedged open, closer
     * broken), a busy corridor door overdue, and a new one not yet inspected.
     */
    private function seedFireDoors($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, building, where, rating, months, [[days ago, failed checks, notes]]]
        $doors = [
            ['FD-01', 'Building C', 'Stair 1, ground floor', 'FD30', 6, [[200, [], null], [20, [], null]]],
            ['FD-02', 'Building C', 'Stair 1, first floor', 'FD30', 6, [[20, ['closes', 'not_propped'], 'Closer arm broken; found wedged open with a fire extinguisher']]],
            ['FD-03', 'Building C', 'Ground floor corridor', 'FD30', 3, [[110, [], null]]],
            ['FD-04', 'Warehouse B', 'Office to warehouse', 'FD60', 6, [[60, ['seals'], 'Smoke seal torn at the top; replaced the same day'], [59, [], null]]],
            ['FD-05', 'Power house', 'Switch room', 'FD60', 6, [[150, [], null]]],
            ['FD-06', 'Workshop', 'Paint store', 'FD60', 6, []],
        ];
        foreach ($doors as [$reference, $buildingName, $where, $rating, $months, $inspections]) {
            $door = FireDoor::create(['reference' => $reference, 'building_id' => $building($buildingName), 'location' => $where, 'rating' => $rating, 'inspect_months' => $months]);
            foreach ($inspections as [$daysAgo, $faults, $notes]) {
                $door->inspections()->create([
                    'inspected_on' => today()->subDays($daysAgo), 'passed' => $faults === [], 'faults' => $faults ?: null,
                    'notes' => $notes, 'user_id' => $people['Derek Lamar']->id,
                ]);
            }
        }
    }

    /**
     * Ladders: most in date, one failed and labelled do-not-use, one
     * overdue and a new kick stool not inspected yet.
     */
    private function seedLadders($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, kind, building, kept, months, [[days ago, failed checks, notes]]]
        $ladders = [
            ['LAD-01', 'stepladder', 'Building C', 'Cleaners’ cupboard, ground floor', 6, [[160, [], null]]],
            ['LAD-02', 'extension', 'Warehouse B', 'Goods in, wall rack', 3, [[100, [], null], [12, ['stiles', 'feet'], 'Stile dented near the third rung; one foot missing']]],
            ['LAD-03', 'platform', 'Warehouse B', 'Aisle 4', 3, [[95, [], null]]],
            ['LAD-04', 'leaning', 'Workshop', 'Back wall', 6, [[40, [], null]]],
            ['LAD-05', 'kick_stool', 'Building C', 'Post room', 6, []],
        ];
        foreach ($ladders as [$reference, $kind, $buildingName, $kept, $months, $inspections]) {
            $ladder = Ladder::create(['reference' => $reference, 'kind' => $kind, 'building_id' => $building($buildingName), 'location' => $kept, 'inspect_months' => $months]);
            foreach ($inspections as [$daysAgo, $faults, $notes]) {
                $ladder->inspections()->create([
                    'inspected_on' => today()->subDays($daysAgo), 'passed' => $faults === [], 'faults' => $faults ?: null,
                    'notes' => $notes, 'user_id' => $people['Derek Lamar']->id,
                ]);
            }
        }
    }

    /**
     * Defibrillators: two ready, one with pads about to expire, one whose
     * weekly check is overdue and one that failed its check today.
     */
    private function seedDefibrillators($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, building, where, model, outside, pads expire in days, battery expires in days, [[days ago, failed checks, notes]]]
        $defibrillators = [
            ['AED-01', 'Building C', 'Reception, by the lifts', 'ZOLL AED Plus', false, 400, 900, [[8, [], null], [1, [], null]]],
            ['AED-02', 'Warehouse B', 'Goods in office', 'Philips HeartStart FRx', false, 20, 700, [[3, [], null]]],
            ['AED-03', 'Building C', 'Main gate', 'Mindray BeneHeart C2', true, 500, 1200, [[2, [], null]]],
            ['AED-04', 'Workshop', 'Canteen', 'ZOLL AED Plus', false, 300, 600, [[15, [], null]]],
            ['AED-05', 'Power house', 'Control room', 'Philips HeartStart FRx', false, 250, 30, [[7, [], null], [0, ['ready', 'battery'], 'Low battery chirp; spare ordered']]],
        ];
        foreach ($defibrillators as [$reference, $buildingName, $where, $model, $outside, $padsDays, $batteryDays, $checks]) {
            $defibrillator = Defibrillator::create([
                'reference' => $reference, 'building_id' => $building($buildingName), 'location' => $where, 'model' => $model, 'outside' => $outside,
                'pads_expire_on' => today()->addDays($padsDays), 'battery_expires_on' => today()->addDays($batteryDays),
            ]);
            foreach ($checks as [$daysAgo, $faults, $notes]) {
                $defibrillator->checks()->create([
                    'checked_on' => today()->subDays($daysAgo), 'passed' => $faults === [], 'faults' => $faults ?: null,
                    'notes' => $notes, 'user_id' => $people['Helena Brandt']->id,
                ]);
            }
        }
    }

    /**
     * Eyewash stations and spill kits: a plumbed eyewash flushed this week,
     * one overdue, bottles about to expire and a spill kit used and not
     * restocked.
     */
    private function seedSafetyStations($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [ref, kind, building, where, contents expire in days, [[days ago, failed checks, notes]]]
        $stations = [
            ['EW-01', 'eyewash_plumbed', 'Warehouse B', 'Battery charging bay', null, [[9, [], null], [2, [], null]]],
            ['EW-02', 'eyewash_plumbed', 'Workshop', 'Paint store', null, [[11, [], null]]],
            ['EW-03', 'eyewash_bottles', 'Workshop', 'Grinding bench', 18, [[20, [], null]]],
            ['DS-01', 'drench_shower', 'Workshop', 'Chemical store', null, [[4, [], null]]],
            ['SK-01', 'spill_oil', 'Warehouse B', 'Forklift refuelling point', 400, [[25, [], null]]],
            ['SK-02', 'spill_chemical', 'Workshop', 'Chemical store', 250, [[6, ['stocked', 'seal'], 'Used on a solvent spill last week; pads and bags not replaced']]],
        ];
        foreach ($stations as [$reference, $kind, $buildingName, $where, $expiresIn, $checks]) {
            $station = SafetyStation::create([
                'reference' => $reference, 'kind' => $kind, 'building_id' => $building($buildingName), 'location' => $where,
                'expires_on' => $expiresIn === null ? null : today()->addDays($expiresIn),
            ]);
            foreach ($checks as [$daysAgo, $faults, $notes]) {
                $station->checks()->create([
                    'checked_on' => today()->subDays($daysAgo), 'passed' => $faults === [], 'faults' => $faults ?: null,
                    'notes' => $notes, 'user_id' => $people['Tom Achebe']->id,
                ]);
            }
        }
    }

    /**
     * Out-of-hours requests: two approved for tonight, one waiting for
     * security, one at the weekend, and a declined one from last week.
     */
    private function seedAfterHours($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        $today = today();
        $nextSaturday = $today->copy()->next(Carbon::SATURDAY);
        // [who, building, area, start, end, reason, status, decided by, note]
        $requests = [
            ['Tom Achebe', 'Building C', 'Server room', $today->copy()->setTime(19, 30), $today->copy()->setTime(23, 0), 'Core switch firmware upgrade', 'approved', 'Sam Okafor', null],
            ['Derek Lamar', 'Warehouse B', 'Goods in', $today->copy()->addDay()->setTime(5, 0), $today->copy()->addDay()->setTime(7, 0), 'Early delivery from the port', 'approved', 'Sam Okafor', 'Gate code changed: ask at the gatehouse'],
            ['Priya Natarajan', 'Building C', 'Finance office', $today->copy()->addDays(2)->setTime(18, 30), $today->copy()->addDays(2)->setTime(21, 0), 'Month-end close', 'pending', null, null],
            ['Helena Brandt', 'Warehouse B', null, $nextSaturday->copy()->setTime(8, 0), $nextSaturday->copy()->setTime(13, 0), 'Stocktake prep', 'approved', 'Sam Okafor', null],
            ['Tom Achebe', 'Building C', 'Roof plant', $today->copy()->subDays(6)->setTime(20, 0), $today->copy()->subDays(6)->setTime(22, 0), 'Look at the chiller alarm', 'declined', 'Sam Okafor', 'Not alone on the roof at night: book it with a contractor'],
        ];
        foreach ($requests as [$who, $buildingName, $area, $startsAt, $endsAt, $reason, $status, $decidedBy, $note]) {
            AfterHoursRequest::create([
                'user_id' => $people[$who]->id, 'building_id' => $building($buildingName), 'area' => $area, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'reason' => $reason, 'status' => $status, 'decided_by_id' => $decidedBy ? $people[$decidedBy]->id : null,
                'decided_at' => $decidedBy ? $startsAt->copy()->subDays(1) : null, 'decision_note' => $note,
            ]);
        }
    }

    /**
     * A count of the plant room store, half done: two items checked, one short.
     */
    private function seedStocktake($people): void
    {
        $plant = Warehouse::where('code', 'PLANT')->sole();
        $stocktake = Stocktake::start($plant, $people['Sam Okafor']);
        $counted = 0;
        foreach ($stocktake->lines()->where('expected', '>', 0)->orderBy('id')->get() as $line) {
            $line->update(['counted' => $counted === 0 ? max(0, $line->expected - 2) : $line->expected]);
            if (++$counted === 2) {
                break;
            }
        }
    }

    /**
     * Parking permits: staff, a contractor, one expired and one revoked.
     * Security issues them.
     */
    private function seedParking($people): void
    {
        $security = Tag::where('name', 'Security')->first();
        $security?->update(['permissions' => array_values(array_unique([...$security->permissions ?? [], 'parking.view', 'parking.create', 'parking.edit']))]);

        // [registration, vehicle, holder, visitor name, car park, from (days), until (days), revoked because]
        $permits = [
            ['AB12CDE', 'Grey VW Golf', 'Alex Morgan', null, 'main', -200, 165, null],
            ['LK70PRN', 'Blue Ford Transit', 'Tom Achebe', null, 'north', -90, 275, null],
            ['HN19DEX', 'Red Nissan Leaf', 'Helena Brandt', null, 'accessible', -30, 335, null],
            ['YD68TRG', 'White Iveco van', null, 'Rosa Ortiz, Apex Lifts', 'visitor', -2, 5, null],
            ['MX15ABC', 'Silver Toyota Yaris', 'Sam Okafor', null, 'main', -400, -35, null],
            ['BD61KLM', 'Black BMW 3 Series', 'Priya Natarajan', null, 'main', -150, 215, 'Car sold; new permit to follow'],
        ];
        foreach ($permits as [$registration, $vehicle, $holder, $visitor, $carPark, $from, $until, $revoked]) {
            ParkingPermit::create([
                'registration' => $registration, 'vehicle' => $vehicle, 'user_id' => $holder ? $people[$holder]->id : null, 'holder_name' => $visitor,
                'car_park' => $carPark, 'valid_from' => today()->addDays($from), 'valid_until' => today()->addDays($until), 'issued_by_id' => $people['Derek Lamar']->id,
                'revoked_at' => $revoked ? now()->subDays(3) : null, 'revoked_by_id' => $revoked ? $people['Derek Lamar']->id : null, 'revoke_reason' => $revoked,
            ]);
        }
    }

    /**
     * Follow-up from the incidents and risks: one overdue, one done.
     */
    private function seedCorrectiveActions($people): void
    {
        $gate = Incident::where('title', 'North gate found unlocked overnight')->sole();
        $cut = Incident::where('title', 'Cut hand on a sheet metal edge')->sole();
        $forklift = Risk::where('title', 'Forklift strikes a pedestrian in the warehouse')->sole();

        // [incident, risk, title, owner, due in days, done note]
        $actions = [
            [$gate, null, 'Get camera 14 back online', 'Sam Okafor', -1, null],
            [$gate, null, 'Add the north gate to the 22:00 lock check sheet', 'Derek Lamar', 5, null],
            [$cut, null, 'Put cut-resistant gloves at every bench', 'Alex Morgan', -10, 'Two boxes at each bench, restocked from stores.'],
            [null, $forklift, 'Install barriers in aisle 4', 'Priya Natarajan', 21, null],
            [null, $forklift, 'Refresher training for forklift drivers', 'Helena Brandt', 10, null],
        ];

        foreach ($actions as [$incident, $risk, $title, $owner, $dueIn, $doneNote]) {
            CorrectiveAction::create([
                'incident_id' => $incident?->id, 'risk_id' => $risk?->id, 'title' => $title, 'owner_id' => $people[$owner]->id,
                'due_on' => today()->addDays($dueIn), 'created_by_id' => $people['Alex Morgan']->id,
                'done_at' => $doneNote ? now()->subDays(12) : null, 'done_by_id' => $doneNote ? $people[$owner]->id : null, 'done_note' => $doneNote,
            ]);
        }
    }

    /**
     * Five courses with a mix of valid, running-out and expired certificates.
     */
    private function seedTraining($people): void
    {
        $courses = collect([
            ['Site induction', null], ['First aid', 36], ['Fire warden', 12], ['Forklift', 60], ['Radiation safety', 12],
        ])->mapWithKeys(fn (array $course): array => [$course[0] => TrainingCourse::create(['name' => $course[0], 'valid_for_months' => $course[1]])]);

        $completed = [
            ['Alex Morgan', 'Site induction', 400], ['Alex Morgan', 'First aid', 300], ['Alex Morgan', 'Fire warden', 350],
            ['Derek Lamar', 'Site induction', 900], ['Derek Lamar', 'First aid', 1100],
            ['Priya Natarajan', 'Site induction', 200], ['Priya Natarajan', 'Forklift', 500],
            ['Tom Achebe', 'Site induction', 700], ['Tom Achebe', 'First aid', 100], ['Tom Achebe', 'Fire warden', 340],
            ['Helena Brandt', 'Site induction', 600], ['Helena Brandt', 'Radiation safety', 380], ['Helena Brandt', 'First aid', 50],
            ['Sam Okafor', 'Site induction', 150],
        ];

        foreach ($completed as [$person, $course, $daysAgo]) {
            $completedOn = today()->subDays($daysAgo);
            TrainingRecord::create([
                'user_id' => $people[$person]->id, 'training_course_id' => $courses[$course]->id,
                'completed_on' => $completedOn, 'expires_on' => $courses[$course]->expiryFor($completedOn),
            ]);
        }
    }

    /**
     * Last week's and this week's rota, so *Copy last week* has something to copy next week.
     */
    private function seedShifts($people): void
    {
        $pattern = [
            ['Tom Achebe', 'Gate', '06:00', '14:00', [0, 1, 2, 3, 4]],
            ['Helena Brandt', 'Control room', '14:00', '22:00', [0, 1, 2, 3, 4]],
            ['Sam Okafor', 'IT desk', '08:00', '16:00', [0, 1, 2, 3, 4]],
            ['Priya Natarajan', 'Control room', '22:00', '06:00', [4, 5, 6]],
        ];

        foreach ([today()->startOfWeek()->subWeek(), today()->startOfWeek()] as $monday) {
            foreach ($pattern as [$person, $position, $start, $end, $days]) {
                foreach ($days as $offset) {
                    [$startsAt, $endsAt] = Shift::timesFor($monday->copy()->addDays($offset)->toDateString(), $start, $end);
                    Shift::create(['user_id' => $people[$person]->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'position' => $position]);
                }
            }
        }
    }

    /**
     * A day at reception: someone on site, two expected and one who has left.
     */
    private function seedVisitors($people): void
    {
        $visits = [
            ['Jo Lindqvist', 'Nordic Boilers', 'Helena Brandt', 'Boiler service', 'V-104', now()->subHours(2), now()->subHours(2), null],
            ['Marta Ruiz', 'Ruiz Audit Partners', 'Derek Lamar', 'Quality audit, building C', null, now()->addHours(2), null, null],
            ['Ken Ito', 'Fast Freight', 'Priya Natarajan', 'Collect outbound pallets', null, now()->addDay()->setTime(9, 30), null, null],
            ['Lena Vogel', null, 'Sam Okafor', 'Laptop handover', 'V-101', now()->subHours(5), now()->subHours(5), now()->subHours(4)],
        ];

        foreach ($visits as [$name, $company, $host, $purpose, $badge, $expected, $arrived, $left]) {
            Visitor::create([
                'name' => $name, 'company' => $company, 'host_id' => $people[$host]->id, 'purpose' => $purpose, 'badge' => $badge,
                'expected_at' => $expected, 'arrived_at' => $arrived, 'left_at' => $left, 'registered_by_id' => $people['Tom Achebe']->id,
            ]);
        }
    }

    /**
     * Four materials with their test results. The S355J2 flange fails its
     * Charpy minimum, so the out-of-spec state is visible.
     */
    private function seedMaterials(): void
    {
        $materials = [
            [
                'material' => ['code' => 'MAT-1001', 'name' => 'Carbon steel plate', 'part_name' => 'Pressure vessel shell plate, 40 mm', 'grade' => 'ASTM A516 Gr.70', 'heat_number' => 'H24A3317',
                    'description' => 'Normalised plate for moderate- and lower-temperature pressure vessels.',
                    'spec_min_yield_mpa' => 260, 'spec_min_uts_mpa' => 485, 'spec_max_uts_mpa' => 620, 'spec_min_elongation_pct' => 21,
                    'spec_min_charpy_avg_j' => 27, 'spec_min_charpy_single_j' => 20, 'charpy_temperature_c' => -46],
                'elements' => ['C' => [null, 0.27, 0.19], 'Mn' => [0.79, 1.30, 1.12], 'Si' => [0.13, 0.45, 0.31], 'P' => [null, 0.025, 0.012], 'S' => [null, 0.025, 0.004],
                    'Cr' => [null, 0.30, 0.05], 'Ni' => [null, 0.40, 0.08], 'Mo' => [null, 0.12, 0.02], 'Cu' => [null, 0.40, 0.11], 'V' => [null, 0.03, 0.004]],
                'tensile' => [['T1', 'Transverse', 342, 538, 27.5, 64.0], ['T2', 'Transverse', 351, 545, 26.0, 62.5], ['T3', 'Longitudinal', 358, 549, 28.5, 66.0]],
                'charpy' => [['C1', -46, 112, 1.21, 55], ['C2', -46, 98, 1.08, 50], ['C3', -46, 125, 1.33, 60]],
            ],
            [
                'material' => ['code' => 'MAT-1002', 'name' => 'Line pipe steel', 'part_name' => 'Seamless pipe, 12" sch 80', 'grade' => 'API 5L X65 PSL2', 'heat_number' => 'H24B0581',
                    'description' => 'Quenched and tempered line pipe for sour service.',
                    'spec_min_yield_mpa' => 450, 'spec_min_uts_mpa' => 535, 'spec_max_uts_mpa' => 760, 'spec_min_elongation_pct' => 18,
                    'spec_min_charpy_avg_j' => 40, 'spec_min_charpy_single_j' => 30, 'charpy_temperature_c' => -20],
                'elements' => ['C' => [null, 0.18, 0.08], 'Mn' => [null, 1.70, 1.42], 'Si' => [null, 0.45, 0.24], 'P' => [null, 0.025, 0.010], 'S' => [null, 0.015, 0.002],
                    'Cr' => [null, 0.50, 0.12], 'Ni' => [null, 0.50, 0.15], 'Mo' => [null, 0.50, 0.10], 'Cu' => [null, 0.50, 0.14], 'V' => [null, 0.10, 0.04], 'Nb' => [null, 0.05, 0.03], 'Ti' => [null, 0.04, 0.015]],
                'tensile' => [['T1', 'Transverse', 512, 604, 31.0, 74.0], ['T2', 'Transverse', 498, 596, 30.5, 72.5]],
                'charpy' => [['C1', -20, 236, 1.92, 100], ['C2', -20, 241, 1.98, 100], ['C3', -20, 228, 1.85, 95]],
            ],
            [
                'material' => ['code' => 'MAT-1003', 'name' => 'Structural steel', 'part_name' => 'Weld neck flange, DN200', 'grade' => 'EN 10025-2 S355J2', 'heat_number' => 'H24C1290',
                    'description' => 'Forged flange; Charpy results below the single-value minimum, held for review.',
                    'spec_min_yield_mpa' => 355, 'spec_min_uts_mpa' => 470, 'spec_max_uts_mpa' => 630, 'spec_min_elongation_pct' => 20,
                    'spec_min_charpy_avg_j' => 27, 'spec_min_charpy_single_j' => 19, 'charpy_temperature_c' => -20],
                'elements' => ['C' => [null, 0.20, 0.18], 'Mn' => [null, 1.60, 1.48], 'Si' => [null, 0.55, 0.38], 'P' => [null, 0.025, 0.021], 'S' => [null, 0.025, 0.011],
                    'Cu' => [null, 0.55, 0.28], 'Ni' => [null, 0.30, 0.10], 'Cr' => [null, 0.30, 0.09]],
                'tensile' => [['T1', 'Longitudinal', 372, 528, 23.0, 58.0], ['T2', 'Longitudinal', 366, 521, 22.5, 56.5]],
                'charpy' => [['C1', -20, 31, 0.42, 20], ['C2', -20, 17, 0.25, 10], ['C3', -20, 34, 0.47, 25]],
            ],
            [
                'material' => ['code' => 'MAT-1004', 'name' => 'Chromium-molybdenum alloy steel', 'part_name' => 'Pump shaft bar, Ø80 mm', 'grade' => 'AISI 4140 QT', 'heat_number' => 'H24D0742',
                    'description' => 'Quenched and tempered bar for rotating equipment.',
                    'spec_min_yield_mpa' => 655, 'spec_min_uts_mpa' => 860, 'spec_max_uts_mpa' => 1000, 'spec_min_elongation_pct' => 16,
                    'spec_min_charpy_avg_j' => 40, 'spec_min_charpy_single_j' => 32, 'charpy_temperature_c' => 20],
                'elements' => ['C' => [0.38, 0.43, 0.41], 'Mn' => [0.75, 1.00, 0.88], 'Si' => [0.15, 0.35, 0.26], 'P' => [null, 0.035, 0.014], 'S' => [null, 0.040, 0.018],
                    'Cr' => [0.80, 1.10, 0.97], 'Mo' => [0.15, 0.25, 0.21], 'Ni' => [null, 0.25, 0.09]],
                'tensile' => [['T1', 'Longitudinal', 712, 905, 19.0, 55.0], ['T2', 'Longitudinal', 698, 892, 18.5, 53.0]],
                'charpy' => [['C1', 20, 68, 0.71, 45], ['C2', 20, 74, 0.78, 50], ['C3', 20, 62, 0.66, 40]],
            ],
        ];

        foreach ($materials as $index => $data) {
            $material = Material::create($data['material']);
            $testedAt = Carbon::now()->subWeeks(10 - $index * 2);

            foreach ($data['elements'] as $element => [$min, $max, $measured]) {
                $material->elements()->create(['element' => $element, 'spec_min_pct' => $min, 'spec_max_pct' => $max, 'measured_pct' => $measured]);
            }
            foreach ($data['tensile'] as [$specimen, $orientation, $yield, $uts, $elongation, $reduction]) {
                $material->tensileTests()->create(['specimen' => $specimen, 'orientation' => $orientation, 'tested_at' => $testedAt, 'yield_mpa' => $yield, 'uts_mpa' => $uts, 'elongation_pct' => $elongation, 'reduction_of_area_pct' => $reduction]);
            }
            foreach ($data['charpy'] as [$specimen, $temperature, $energy, $expansion, $shear]) {
                $material->charpyTests()->create(['specimen' => $specimen, 'notch' => 'V', 'temperature_c' => $temperature, 'energy_j' => $energy, 'lateral_expansion_mm' => $expansion, 'shear_pct' => $shear, 'tested_at' => $testedAt->copy()->addDay()]);
            }
        }
    }

    /**
     * Fire risk assessments: one building in date with an overdue action,
     * one overdue for review, one high-risk and recent, and the radiation
     * lab never assessed.
     */
    private function seedFireRiskAssessments($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [building, days ago, assessor, risk, review months, summary, [[action, priority, days after, done]]]
        $assessments = [
            ['Building C', 300, 'Kim Shaw, Safe Fire Ltd', 'tolerable', 12, 'Good general standard. Housekeeping on the second floor needs watching.', [
                ['Clear storage from the second-floor escape corridor', 'medium', 30, true],
                ['Replace the missing fire action notice by the lift', 'low', 90, false],
                ['Service the self-closer on the kitchen door', 'medium', 30, false],
            ]],
            ['Warehouse B', 400, 'Kim Shaw, Safe Fire Ltd', 'moderate', 12, 'Large open storage. Sprinkler coverage good; travel distances near the limit in aisle 6.', [
                ['Mark and keep clear the aisle 6 fire exit route', 'high', 7, true],
            ]],
            ['Workshop', 20, 'Derek Lamar (competent person)', 'substantial', 6, 'Hot work and flammable liquids in the same bay. Needs separating before the next review.', [
                ['Move the flammable liquids cabinet out of the welding bay', 'high', 7, false],
                ['Hot work permit for all welding outside the booth', 'high', 7, true],
                ['Add a second exit sign above the rear roller door', 'medium', 30, false],
            ]],
            ['Gatehouse', 200, 'Kim Shaw, Safe Fire Ltd', 'trivial', 24, null, []],
        ];
        foreach ($assessments as [$buildingName, $daysAgo, $assessor, $risk, $months, $summary, $actions]) {
            $assessment = FireRiskAssessment::create([
                'building_id' => $building($buildingName), 'assessed_on' => today()->subDays($daysAgo), 'assessor' => $assessor,
                'risk_level' => $risk, 'review_months' => $months, 'summary' => $summary, 'user_id' => $people['Derek Lamar']->id,
            ]);
            foreach ($actions as [$description, $priority, $daysAfter, $done]) {
                $assessment->actions()->create([
                    'description' => $description, 'priority' => $priority, 'due_on' => today()->subDays($daysAgo - $daysAfter),
                    'done_on' => $done ? today()->subDays(max(0, $daysAgo - $daysAfter + 2)) : null, 'done_by_id' => $done ? $people['Derek Lamar']->id : null,
                ]);
            }
        }
    }

    /**
     * Building certificates: most in date, a fire alarm service about to
     * expire, a lapsed sprinkler service and an unsatisfactory EICR, plus
     * a renewed gas safety certificate with its history.
     */
    private function seedBuildingCertificates($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [building, kind, issued days ago, issued by, reference, satisfactory, notes]
        $certificates = [
            ['Building C', 'gas_safety', 665, 'North Heating Ltd', 'GS-2291', true, null],
            ['Building C', 'gas_safety', 300, 'North Heating Ltd', 'GS-2417', true, null],
            ['Building C', 'eicr', 1460, 'Brightline Electrical', 'EICR-0388', true, null],
            ['Building C', 'fire_alarm', 170, 'Firewatch Systems', null, true, null],
            ['Building C', 'epc', 900, 'GreenRate Assessors', '0312-4471-8820', true, 'Rating C (69)'],
            ['Warehouse B', 'sprinklers', 380, 'Aqua Fire Protection', 'SP-114', true, null],
            ['Warehouse B', 'eicr', 30, 'Brightline Electrical', 'EICR-0511', false, 'C2: damaged distribution board cover in goods in; no RCD protection on the yard sockets.'],
            ['Warehouse B', 'fire_alarm', 60, 'Firewatch Systems', null, true, null],
            ['Radiation lab', 'boiler', 100, 'North Heating Ltd', null, true, null],
            ['Radiation lab', 'legionella', 400, 'Clearwater Consultants', 'LRA-77', true, null],
            ['Power house', 'lightning', 200, 'Strike Safe', 'LP-9', true, null],
        ];
        foreach ($certificates as [$buildingName, $kind, $daysAgo, $issuedBy, $reference, $satisfactory, $notes]) {
            BuildingCertificate::create([
                'building_id' => $building($buildingName), 'kind' => $kind, 'reference' => $reference, 'issued_on' => today()->subDays($daysAgo),
                'expires_on' => today()->subDays($daysAgo)->addMonthsNoOverflow(BuildingCertificate::KINDS[$kind]['months']),
                'issued_by' => $issuedBy, 'satisfactory' => $satisfactory, 'notes' => $notes, 'user_id' => $people['Alex Morgan']->id,
            ]);
        }
    }

    /**
     * Racking: two runs in good order, one with amber damage waiting for a
     * repair, one with red damage reported this morning, and one whose
     * monthly inspection is overdue.
     */
    private function seedRacking($people): void
    {
        $main = Warehouse::where('code', 'MAIN')->value('id');
        // [ref, description, [[days ago, kind, inspector]], [[days ago, where, severity, what, repaired days ago]]]
        $runs = [
            ['AISLE 1', 'Pallet racking, 8 bays × 4 levels, 1000 kg per level', [[200, 'expert', 'R. Patel, SEMA approved'], [12, 'internal', 'Priya Natarajan']], []],
            ['AISLE 2', 'Pallet racking, 8 bays × 4 levels, 1000 kg per level', [[200, 'expert', 'R. Patel, SEMA approved'], [12, 'internal', 'Priya Natarajan']], [
                [60, 'Bay 2, front upright, level 0', 'green', 'Small dent, within tolerance', null],
            ]],
            ['AISLE 3', 'Pallet racking, 6 bays × 5 levels', [[200, 'expert', 'R. Patel, SEMA approved'], [12, 'internal', 'Priya Natarajan']], [
                [10, 'Bay 4, rear upright, level 1', 'amber', 'Upright bent about 5 mm by a reach truck', null],
            ]],
            ['AISLE 4', 'Pallet racking, 6 bays × 5 levels', [[200, 'expert', 'R. Patel, SEMA approved'], [12, 'internal', 'Priya Natarajan']], [
                [0, 'Bay 5, beam level 2', 'red', 'Beam connector sheared, beam dropped at one end', null],
                [90, 'Bay 1, footplate', 'amber', 'Footplate anchor bolt missing', 70],
            ]],
            ['MEZZ', 'Long-span shelving under the mezzanine', [[300, 'expert', 'R. Patel, SEMA approved'], [45, 'internal', 'Priya Natarajan']], []],
        ];
        foreach ($runs as [$reference, $description, $inspections, $damages]) {
            $run = RackingRun::create(['warehouse_id' => $main, 'reference' => $reference, 'description' => $description]);
            foreach ($inspections as [$daysAgo, $kind, $inspector]) {
                $run->inspections()->create(['inspected_on' => today()->subDays($daysAgo), 'kind' => $kind, 'inspector' => $inspector, 'user_id' => $people['Priya Natarajan']->id]);
            }
            foreach ($damages as [$daysAgo, $where, $severity, $what, $repairedDaysAgo]) {
                $run->damages()->create([
                    'found_on' => today()->subDays($daysAgo), 'position' => $where, 'severity' => $severity, 'description' => $what,
                    'reported_by_id' => $people['Tom Achebe']->id, 'repaired_on' => $repairedDaysAgo === null ? null : today()->subDays($repairedDaysAgo),
                    'repaired_by_id' => $repairedDaysAgo === null ? null : $people['Priya Natarajan']->id,
                ]);
            }
        }
    }

    private function seedForklifts($people): void
    {
        $purchasing = Tag::where('name', 'Purchasing')->first();
        $purchasing?->update(['permissions' => array_values(array_unique([...$purchasing->permissions ?? [], 'forklifts.view', 'forklifts.check', 'forklifts.edit']))]);

        // [person, kinds, trained years ago, expires in days]
        foreach ([
            ['Priya Natarajan', ['counterbalance', 'reach'], 1, 730],
            ['Tom Achebe', ['counterbalance'], 3, 40],
            ['Derek Lamar', ['pallet_truck'], 3, -20],
        ] as [$name, $kinds, $yearsAgo, $expiresInDays]) {
            ForkliftOperator::create([
                'user_id' => $people[$name]->id, 'kinds' => $kinds, 'certificate' => 'RTITB '.random_int(100000, 999999),
                'trained_on' => today()->subYears($yearsAgo), 'expires_on' => today()->addDays($expiresInDays),
            ]);
        }

        $main = Warehouse::where('code', 'MAIN')->value('id');
        // [ref, kind, make, [[days ago, by, hours, faults, notes]]]
        $trucks = [
            ['FLT 1', 'counterbalance', 'Linde E20 electric', [[2, 'Priya Natarajan', 4210, [], null], [1, 'Tom Achebe', 4216, [], null], [0, 'Priya Natarajan', 4221, [], null]]],
            ['FLT 2', 'counterbalance', 'Toyota 8FBE18', [[1, 'Tom Achebe', 9870, [], null], [0, 'Tom Achebe', 9874, ['warnings'], 'Reversing alarm silent. Key out and tagged off.']]],
            ['RT 1', 'reach', 'Jungheinrich ETV 214', [[1, 'Priya Natarajan', 2310, [], null]]],
            ['PPT 1', 'pallet_truck', 'BT Levio LWE130', []],
        ];
        foreach ($trucks as [$reference, $kind, $make, $checks]) {
            $truck = Forklift::create(['reference' => $reference, 'kind' => $kind, 'make_model' => $make, 'warehouse_id' => $main]);
            foreach ($checks as [$daysAgo, $by, $hours, $faults, $notes]) {
                $truck->checks()->create([
                    'checked_on' => today()->subDays($daysAgo), 'hours' => $hours, 'passed' => $faults === [], 'faults' => $faults,
                    'notes' => $notes, 'user_id' => $people[$by]->id,
                ]);
            }
        }
    }

    private function seedLev($people): void
    {
        $workshop = Building::where('name', 'Workshop')->value('id');
        $lab = Building::where('name', 'Radiation lab')->value('id');
        // [ref, name, takes away, building, where, design m/s, months, [[days ago, passed, measured, findings]]]
        $systems = [
            ['LEV 1', 'Welding bay extraction arms', 'Mild steel welding fume', $workshop, 'Welding bay', 0.50, 14, [[400, true, 0.62, null]]],
            ['LEV 2', 'Woodwork dust extractor', 'Hardwood and MDF dust', $workshop, 'Joinery corner', 20.00, 14, [[380, true, 21.40, null], [5, false, 14.20, 'Duct to the planer split and leaking; airflow well below design.']]],
            ['LEV 3', 'Fume cupboard', 'Solvent and acid vapour', $lab, 'Prep room', 0.50, 14, [[30, true, 0.55, null]]],
            ['LEV 4', 'Battery charging bay extract', 'Hydrogen from charging lead-acid batteries', Building::where('name', 'Warehouse B')->value('id'), 'Charging bay', null, 14, []],
        ];
        foreach ($systems as [$reference, $name, $controls, $building, $where, $velocity, $months, $exams]) {
            $system = LevSystem::create(['reference' => $reference, 'name' => $name, 'controls' => $controls, 'building_id' => $building, 'location' => $where, 'design_velocity' => $velocity, 'exam_months' => $months]);
            foreach ($exams as [$daysAgo, $passed, $measured, $findings]) {
                $system->examinations()->create([
                    'examined_on' => today()->subDays($daysAgo), 'examiner' => 'AirSafe Ventilation Ltd', 'passed' => $passed,
                    'measured_velocity' => $measured, 'findings' => $findings, 'report_ref' => 'AS-'.random_int(1000, 9999), 'user_id' => $people['Priya Natarajan']->id,
                ]);
            }
        }
    }

    private function seedEvacuationPlans($people): void
    {
        $building = fn (string $name): ?int => Building::where('name', $name)->value('id');
        // [person, building, where, needs, temporary until (days), alert, route, equipment, reviewed days ago, agreed, buddies]
        $plans = [
            ['Helena Brandt', 'Building C', 'First floor, finance office', ['mobility'], null, null,
                "Buddies go with her to the refuge at stair 2 and stay with her.\nOne buddy tells the fire warden at the assembly point where she is.\nTrained staff bring her down in the evacuation chair if the fire service asks.",
                'Evacuation chair at stair 2, first floor', 320, true, ['Tom Achebe', 'Sam Okafor']],
            ['Derek Lamar', 'Workshop', 'Workshop floor', ['hearing'], null, 'Vibrating pager linked to the fire alarm; buddy checks the workshop on the way out',
                'Leaves by the workshop roller door to the assembly point like everyone else.', null, 400, true, ['Alex Morgan']],
            ['Sam Okafor', 'Warehouse B', 'Ground floor office', ['mobility'], 35, null,
                'On crutches until the cast comes off. Leaves by the ground-floor office fire door, not the loading bay. A buddy walks with him and carries his things.',
                null, 10, false, ['Priya Natarajan']],
        ];
        foreach ($plans as [$name, $where, $location, $needs, $until, $alert, $route, $equipment, $reviewedDaysAgo, $agreed, $buddies]) {
            $plan = EvacuationPlan::create([
                'user_id' => $people[$name]->id, 'building_id' => $building($where), 'location' => $location, 'needs' => $needs,
                'temporary_until' => $until === null ? null : today()->addDays($until), 'alert' => $alert, 'route' => $route, 'equipment' => $equipment,
                'reviewed_on' => today()->subDays($reviewedDaysAgo), 'agreed_at' => $agreed ? today()->subDays($reviewedDaysAgo - 2)->setTime(10, 0) : null,
                'author_id' => $people['Alex Morgan']->id,
            ]);
            $plan->buddies()->sync(array_map(fn (string $buddy): int => $people[$buddy]->id, $buddies));
        }
    }

    private function seedSafetyRoles($people): void
    {
        $building = fn (string $name): int => Building::where('name', $name)->value('id');
        $firstAider = SafetyRole::create(['name' => 'First aider', 'training_course_id' => TrainingCourse::where('name', 'First aid')->value('id')]);
        $marshal = SafetyRole::create(['name' => 'Fire marshal', 'training_course_id' => TrainingCourse::where('name', 'Fire warden')->value('id')]);

        // [role, building, needed, holders]
        foreach ([
            [$firstAider, 'Building C', 2, ['Alex Morgan', 'Helena Brandt']],
            [$marshal, 'Building C', 2, ['Alex Morgan', 'Tom Achebe']],
            [$firstAider, 'Workshop', 1, ['Derek Lamar']],
            [$marshal, 'Workshop', 1, []],
            [$firstAider, 'Warehouse B', 1, ['Tom Achebe']],
            [$marshal, 'Warehouse B', 1, ['Tom Achebe']],
        ] as [$role, $name, $needed, $holders]) {
            $role->targets()->create(['building_id' => $building($name), 'needed' => $needed]);
            foreach ($holders as $holder) {
                $role->holders()->create(['user_id' => $people[$holder]->id, 'building_id' => $building($name)]);
            }
        }
    }

    private function seedStartDatesAndManagers($people): void
    {
        // [person, started days ago, manager]
        foreach ([
            ['Alex Morgan', 2900, null],
            ['Helena Brandt', 2200, 'Alex Morgan'],
            ['Derek Lamar', 1830, 'Alex Morgan'],
            ['Priya Natarajan', 1100, 'Helena Brandt'],
            ['Tom Achebe', 745, 'Derek Lamar'],
            ['Sam Okafor', 75, 'Priya Natarajan'],
        ] as [$name, $daysAgo, $manager]) {
            $people[$name]->update(['started_on' => today()->subDays($daysAgo), 'manager_id' => $manager === null ? null : $people[$manager]->id]);
        }
    }

    private function seedRightToWork($people): void
    {
        // [person, checked days ago, method, document, expires in days]; Tom has no check on file.
        foreach ([
            ['Alex Morgan', 2905, 'manual', 'passport_uk', null],
            ['Helena Brandt', 2205, 'online', 'evisa', null],
            ['Derek Lamar', 1835, 'manual', 'birth_certificate', null],
            ['Priya Natarajan', 400, 'online', 'evisa', 45],
            ['Sam Okafor', 80, 'idvt', 'passport_uk', null],
        ] as [$name, $daysAgo, $method, $document, $expiresIn]) {
            RightToWorkCheck::create([
                'user_id' => $people[$name]->id, 'checked_on' => today()->subDays($daysAgo), 'method' => $method, 'document' => $document,
                'expires_on' => $expiresIn === null ? null : today()->addDays($expiresIn), 'checked_by_id' => $people['Alex Morgan']->id,
            ]);
        }
    }

    private function seedDrivingLicences($people): void
    {
        $fleet = Tag::where('name', 'Purchasing')->first();
        $fleet?->update(['permissions' => array_values(array_unique([...$fleet->permissions ?? [], 'driving_licences.view', 'driving_licences.edit']))]);

        // [person, checked days ago, valid, categories, points, photocard expires in days, notes]
        foreach ([
            ['Derek Lamar', 150, true, 'B, BE, C1', 0, 2400, null],
            ['Tom Achebe', 80, true, 'B', 6, 1800, 'Two speeding offences; checks every 3 months.'],
            ['Priya Natarajan', 200, true, 'B', 3, 900, null],
        ] as [$name, $daysAgo, $valid, $categories, $points, $expiresIn, $notes]) {
            DrivingLicenceCheck::create([
                'user_id' => $people[$name]->id, 'checked_on' => today()->subDays($daysAgo), 'valid' => $valid, 'categories' => $categories,
                'points' => $points, 'licence_expires_on' => today()->addDays($expiresIn), 'notes' => $notes, 'checked_by_id' => $people['Alex Morgan']->id,
            ]);
        }
    }

    private function seedProbations($people): void
    {
        // Sam is part way through a four-month probation with the midpoint review due; Tom passed his.
        $sam = $people['Sam Okafor'];
        Probation::create([
            'user_id' => $sam->id, 'starts_on' => $sam->started_on, 'midpoint_on' => $sam->started_on->copy()->addMonthsNoOverflow(2),
            'ends_on' => $sam->started_on->copy()->addMonthsNoOverflow(4), 'created_by_id' => $people['Alex Morgan']->id,
        ]);

        $tom = $people['Tom Achebe'];
        $probation = Probation::create([
            'user_id' => $tom->id, 'starts_on' => $tom->started_on, 'midpoint_on' => $tom->started_on->copy()->addMonthsNoOverflow(3),
            'ends_on' => $tom->started_on->copy()->addMonthsNoOverflow(6), 'outcome' => 'passed', 'closed_on' => $tom->started_on->copy()->addMonthsNoOverflow(6),
            'created_by_id' => $people['Alex Morgan']->id,
        ]);
        $probation->reviews()->create([
            'stage' => 'midpoint', 'held_on' => $probation->midpoint_on, 'outcome' => 'on_track', 'reviewer_id' => $people['Derek Lamar']->id,
            'notes' => "Settled in well on the warehouse floor.\nForklift refresher booked for next month.",
        ]);
        $probation->reviews()->create([
            'stage' => 'final', 'held_on' => $probation->closed_on, 'outcome' => 'passed', 'reviewer_id' => $people['Derek Lamar']->id,
            'notes' => 'Reliable, picks up new routes quickly. Confirmed in post.',
        ]);
    }

    private function seedOneToOnes($people): void
    {
        // [person, manager, kind, held days ago, rating, next one-to-one in days, notes]
        foreach ([
            ['Helena Brandt', 'Alex Morgan', 'appraisal', 200, 'exceeding', null, 'Led the warehouse move without losing a day of dispatch. Wants to take on the second site next year.'],
            ['Priya Natarajan', 'Helena Brandt', 'appraisal', 380, 'meeting', null, 'Solid year on purchasing. Agreed to work towards CIPS level 4.'],
            ['Tom Achebe', 'Derek Lamar', 'appraisal', 300, 'meeting', null, 'Good year. Work on paperwork accuracy at goods-in.'],
            ['Tom Achebe', 'Derek Lamar', 'one_to_one', 40, null, -12, "Points on his licence: agreed he won't drive pool vans until the next check.\nAsked about the team leader role."],
            ['Sam Okafor', 'Priya Natarajan', 'one_to_one', 20, null, 8, 'Settling in. Shadowing supplier calls this month.'],
        ] as [$name, $manager, $kind, $daysAgo, $rating, $nextIn, $notes]) {
            OneToOne::create([
                'user_id' => $people[$name]->id, 'manager_id' => $people[$manager]->id, 'kind' => $kind, 'held_on' => today()->subDays($daysAgo),
                'rating' => $rating, 'manager_notes' => $notes, 'next_on' => $nextIn === null ? null : today()->addDays($nextIn),
            ]);
        }
    }

    private function seedHealthSurveillance($people): void
    {
        // [person, kind, why, [checked days ago, outcome, next due in days, notes] or null]
        foreach ([
            ['Tom Achebe', 'hearing', 'Works next to the baler and compressor', [330, 'fit', 35, null]],
            ['Tom Achebe', 'havs', 'Uses the floor scrubber and impact drivers', [400, 'restrictions', -35, 'No more than 2 hours a day on the impact driver.']],
            ['Derek Lamar', 'skin', 'Handles cleaning chemicals', [120, 'refer', 245, 'Dermatitis on both hands; referred to occupational health.']],
            ['Sam Okafor', 'hearing', 'Starts on the warehouse floor', null],
            ['Priya Natarajan', 'night_work', 'On the night shift rota', [60, 'fit', 305, null]],
        ] as [$name, $kind, $why, $check]) {
            HealthSurveillanceEnrolment::create(['user_id' => $people[$name]->id, 'kind' => $kind, 'reason' => $why]);
            if ($check !== null) {
                [$daysAgo, $outcome, $dueIn, $notes] = $check;
                HealthSurveillanceCheck::create([
                    'user_id' => $people[$name]->id, 'kind' => $kind, 'checked_on' => today()->subDays($daysAgo), 'outcome' => $outcome,
                    'next_due_on' => today()->addDays($dueIn), 'provider' => 'Occupational health nurse', 'notes' => $notes, 'recorded_by_id' => $people['Alex Morgan']->id,
                ]);
            }
        }
    }

    private function seedTrainingRequests($people): void
    {
        $forklift = TrainingCourse::where('name', 'like', '%orklift%')->first();
        // [person, course or title, provider, cost, wanted in days, reason, status, decided by]
        foreach ([
            ['Sam Okafor', $forklift?->id, $forklift ? null : 'Counterbalance forklift (novice)', 'RTITB Midlands', 650, 45, 'I’m covering goods-in on lates and need to unload pallets without waiting for someone licensed.', 'pending', null],
            ['Tom Achebe', null, 'First aid at work (3 days)', 'St John Ambulance', 245, 30, 'The warehouse is a first aider short on nights.', 'approved', 'Derek Lamar'],
            ['Priya Natarajan', null, 'CIPS Level 4 Diploma', 'CIPS', 2350, 120, 'Agreed in my appraisal; covers contract management for the new supplier framework.', 'booked', 'Helena Brandt'],
        ] as [$name, $courseId, $title, $provider, $cost, $wantedIn, $reason, $status, $decidedBy]) {
            TrainingRequest::create([
                'user_id' => $people[$name]->id, 'training_course_id' => $courseId, 'title' => $courseId ? null : $title, 'provider' => $provider, 'cost' => $cost,
                'wanted_by' => today()->addDays($wantedIn), 'reason' => $reason, 'status' => $status,
                'decided_by_id' => $decidedBy ? $people[$decidedBy]->id : null, 'decided_at' => $decidedBy ? now()->subDays(3) : null,
                'booked_on' => $status === 'booked' ? today()->addDays($wantedIn) : null, 'booked_by_id' => $status === 'booked' ? $people['Alex Morgan']->id : null,
            ]);
        }
    }

    private function seedExitInterviews($people): void
    {
        $checklist = LeaverChecklist::where('user_id', $people['Derek Lamar']->id)->first();
        $checklist?->exitInterview()->create([
            'held_on' => today()->subDay(), 'held_by_id' => $people['Helena Brandt']->id, 'reasons' => ['progression', 'commute'], 'would_return' => 'maybe',
            'comments' => "Offered a site manager role nearer home.\nWould like to hear about any senior roles at the second site.",
        ]);
    }

    private function seedTimesheets($people): void
    {
        $thisWeek = today()->startOfWeek();
        // [person, weeks ago, status, hours Monday to Friday, decided by]
        foreach ([
            ['Tom Achebe', 2, 'approved', [8, 8, 8, 8, 6.5], 'Derek Lamar'],
            ['Sam Okafor', 1, 'submitted', [7.5, 7.5, 9, 7.5, 7.5], null],
            ['Sam Okafor', 0, 'draft', [7.5, 7.5], null],
        ] as [$name, $weeksAgo, $status, $hours, $decidedBy]) {
            $week = $thisWeek->copy()->subWeeks($weeksAgo);
            $timesheet = Timesheet::create([
                'user_id' => $people[$name]->id, 'week_starts_on' => $week, 'status' => $status,
                'submitted_at' => $status === 'draft' ? null : $week->copy()->addDays(4)->setTime(17, 10),
                'decided_by_id' => $decidedBy ? $people[$decidedBy]->id : null, 'decided_at' => $decidedBy ? $week->copy()->addDays(7)->setTime(9, 0) : null,
            ]);
            foreach ($hours as $offset => $worked) {
                $timesheet->entries()->create(['worked_on' => $week->copy()->addDays($offset), 'hours' => $worked, 'note' => $worked > 8 ? 'Stayed for the late delivery' : null]);
            }
        }
    }

    private function seedShiftSwaps($people): void
    {
        // Tom offers his next shift to anyone; Sam has taken one of Priya's, waiting for approval.
        $toms = Shift::where('user_id', $people['Tom Achebe']->id)->where('starts_at', '>', now())->orderBy('starts_at')->first();
        if ($toms) {
            ShiftSwap::create(['shift_id' => $toms->id, 'from_user_id' => $toms->user_id, 'reason' => 'Hospital appointment', 'status' => 'offered']);
        }
        $priyas = Shift::where('user_id', $people['Priya Natarajan']->id)->where('starts_at', '>', now()->addDays(2))->orderBy('starts_at')->first();
        if ($priyas) {
            ShiftSwap::create(['shift_id' => $priyas->id, 'from_user_id' => $priyas->user_id, 'offered_to_id' => $people['Sam Okafor']->id, 'taken_by_id' => $people['Sam Okafor']->id, 'reason' => 'Childcare', 'status' => 'taken']);
        }
    }

    private function seedSicknessHistory($people): void
    {
        // Tom has had several short absences this year (a Bradford score worth an informal chat).
        foreach ([[200, 199], [150, 150], [95, 94], [60, 60]] as [$fromDaysAgo, $toDaysAgo]) {
            $from = today()->subDays($fromDaysAgo);
            $to = today()->subDays($toDaysAgo);
            if ($from->isWeekend()) {
                continue;
            }
            LeaveRequest::create([
                'user_id' => $people['Tom Achebe']->id, 'type' => 'sick', 'starts_on' => $from, 'ends_on' => $to, 'days' => LeaveRequest::workingDays($from, $to),
                'status' => 'approved', 'decided_by_id' => $people['Derek Lamar']->id, 'decided_at' => $from,
            ]);
        }
    }

    private function seedEvents($people): void
    {
        // A full summer barbecue with someone waiting, and an open day with no limit.
        $barbecue = CompanyEvent::create([
            'title' => 'Summer barbecue', 'description' => "Burgers, games and a raffle for the local hospice.\nPartners welcome.", 'location' => 'Yard behind the canteen',
            'starts_at' => today()->addDays(20)->setTime(16, 0), 'ends_at' => today()->addDays(20)->setTime(19, 0), 'capacity' => 2,
            'signups_close_at' => today()->addDays(18)->setTime(17, 0), 'ask' => 'Any dietary needs?', 'organiser_id' => $people['Derek Lamar']->id,
        ]);
        $barbecue->signups()->create(['user_id' => $people['Tom Achebe']->id, 'status' => 'going', 'answer' => 'Vegetarian']);
        $barbecue->signups()->create(['user_id' => $people['Priya Natarajan']->id, 'status' => 'going', 'answer' => 'None']);
        $barbecue->signups()->create(['user_id' => $people['Sam Okafor']->id, 'status' => 'waitlist', 'answer' => 'No nuts']);

        $openDay = CompanyEvent::create([
            'title' => 'Families open day', 'location' => 'Main warehouse', 'starts_at' => today()->addDays(45)->setTime(10, 0),
            'ends_at' => today()->addDays(45)->setTime(14, 0), 'organiser_id' => $people['Derek Lamar']->id,
        ]);
        $openDay->signups()->create(['user_id' => $people['Tom Achebe']->id, 'status' => 'going']);
    }

    private function seedKnowledgeBase($people): void
    {
        $articles = [
            ['IT', 'Reset your password', 'Locked out or forgotten it? Do this before raising a ticket.', "Go to the sign-in page and choose Forgotten password.\n\nEnter your work email. A link arrives within a few minutes; check your junk folder if not.\n\nThe link works for an hour. Pick a password of at least 12 characters you don't use anywhere else.", 41],
            ['IT', 'Connect to the guest Wi-Fi', null, "Join the network called FortVale-Guest.\n\nThe password is on the board in reception and changes every Monday.", 17],
            ['IT', 'Printer says paper jam but there is none', 'Usually a scrap of paper behind the back panel.', "Turn the printer off and open the back panel.\n\nPull out any scraps gently, close the panel and turn it back on.\n\nIf it still says jammed, raise a ticket with the printer's name (on the sticker at the front).", 9],
            ['Facilities', 'Book a meeting room', null, "Use Rooms in the sidebar. Pick the room and time; recurring bookings are under More options.\n\nCancel bookings you no longer need so others can use the room.", 5],
        ];
        foreach ($articles as [$category, $title, $summary, $body, $views]) {
            $article = KbArticle::create([
                'title' => $title, 'category' => $category, 'summary' => $summary, 'body' => $body, 'is_published' => true,
                'author_id' => $people['Derek Lamar']->id, 'updated_by_id' => $people['Derek Lamar']->id, 'published_at' => now()->subDays($views),
            ]);
            $article->forceFill(['view_count' => $views])->save();
        }
        KbArticle::create([
            'title' => 'Set up email on your phone', 'category' => 'IT', 'body' => 'Draft: steps for iPhone and Android to follow.', 'is_published' => false,
            'author_id' => $people['Derek Lamar']->id, 'updated_by_id' => $people['Derek Lamar']->id,
        ]);
        KbArticle::where('title', 'Reset your password')->first()?->votes()->createMany([
            ['user_id' => $people['Tom Achebe']->id, 'helpful' => true],
            ['user_id' => $people['Priya Natarajan']->id, 'helpful' => true],
        ]);
    }

    private function seedSkills($people): void
    {
        // Only Tom can drive the reach truck on his own: a gap the matrix flags.
        $skills = collect([['Reach truck', 'Warehouse'], ['Goods in booking', 'Warehouse'], ['Payroll run', 'Office'], ['First response IT', 'Office']])
            ->mapWithKeys(fn (array $skill): array => [$skill[0] => Skill::create(['name' => $skill[0], 'category' => $skill[1]])]);
        $ratings = [
            ['Tom Achebe', 'Reach truck', 4], ['Tom Achebe', 'Goods in booking', 3], ['Sam Okafor', 'Reach truck', 2], ['Sam Okafor', 'Goods in booking', 3],
            ['Priya Natarajan', 'Payroll run', 4], ['Priya Natarajan', 'First response IT', 3], ['Derek Lamar', 'First response IT', 4], ['Derek Lamar', 'Payroll run', 1],
        ];
        foreach ($ratings as [$name, $skill, $level]) {
            $skills[$skill]->ratings()->create(['user_id' => $people[$name]->id, 'level' => $level, 'assessed_by_id' => $people['Derek Lamar']->id, 'assessed_on' => today()->subDays(30)]);
        }
    }

    private function seedLockups($people): void
    {
        // Tom locks up each night; last night Warehouse B's roller door wouldn't close.
        $security = Tag::where('name', 'Security')->first();
        $security?->update(['permissions' => array_values(array_unique([...$security->permissions ?? [], 'lockups.view', 'lockups.create']))]);
        $warehouse = Building::where('name', 'Warehouse B')->first();
        LockupPoint::replaceFor(null, ['Fire exits closed and barred', 'Windows shut', 'Lights off', 'Kitchen appliances off']);
        LockupPoint::replaceFor($warehouse->id, ['Roller doors down', 'Yard gate locked']);

        foreach ([2, 1] as $daysAgo) {
            foreach (Building::whereIn('name', ['Building C', 'Warehouse B'])->get() as $building) {
                $faulty = $daysAgo === 1 && $building->is($warehouse);
                $items = LockupPoint::forBuilding($building)->map(fn (LockupPoint $point): array => [
                    'point' => $point->name,
                    'is_secure' => ! ($faulty && $point->name === 'Roller doors down'),
                    'note' => $faulty && $point->name === 'Roller doors down' ? 'Door 3 stops a foot short of the floor.' : null,
                ]);
                LockupCheck::create([
                    'building_id' => $building->id, 'checked_by_id' => $people['Tom Achebe']->id, 'checked_at' => today()->subDays($daysAgo)->setTime(18, 40),
                    'alarm_set' => true, 'problems' => $items->where('is_secure', false)->count(),
                ])->items()->createMany($items->all());
            }
        }
    }

    private function seedAlarmActivations($people): void
    {
        // Warehouse B has had two false alarms this year: the page warns about police response.
        $security = Tag::where('name', 'Security')->first();
        $security?->update(['permissions' => array_values(array_unique([...$security->permissions ?? [], 'alarms.view', 'alarms.create']))]);
        $warehouse = Building::where('name', 'Warehouse B')->value('id');
        $tom = $people['Tom Achebe']->id;
        AlarmActivation::create(['building_id' => $warehouse, 'activated_at' => now()->subMonths(5)->setTime(2, 14), 'zone' => 'Zone 2, racking', 'cause' => 'fault', 'attended_by_id' => $tom, 'attended_at' => now()->subMonths(5)->setTime(2, 41), 'reset_at' => now()->subMonths(5)->setTime(2, 55), 'notes' => 'Detector head failing; replaced the next day.', 'recorded_by_id' => $tom]);
        AlarmActivation::create(['building_id' => $warehouse, 'activated_at' => now()->subDays(12)->setTime(23, 5), 'zone' => 'Zone 4, goods in', 'cause' => 'false_alarm', 'attended_by_id' => $tom, 'attended_at' => now()->subDays(12)->setTime(23, 30), 'police_called' => true, 'police_reference' => 'CAD 1187', 'reset_at' => now()->subDays(12)->setTime(23, 48), 'notes' => 'Balloon from the staff party drifting past the sensor.', 'recorded_by_id' => $tom]);
        AlarmActivation::create(['building_id' => Building::where('name', 'Building C')->value('id'), 'activated_at' => now()->subDays(2)->setTime(6, 2), 'cause' => 'unknown', 'recorded_by_id' => $tom]);
    }

    private function seedCctvRequests($people): void
    {
        // One police request released on a USB stick, and Tom's request waiting for Alex.
        $released = now()->subDays(6);
        CctvRequest::create([
            'requested_by_id' => $people['Tom Achebe']->id, 'requester_name' => 'Thames Valley Police', 'reason' => 'police', 'cameras' => 'Car park cameras 3 and 4',
            'footage_from' => $released->copy()->subDay()->setTime(22, 0), 'footage_to' => $released->copy()->subDay()->setTime(23, 30), 'details' => 'A van in the visitor car park was broken into overnight. PC Morris asked for the footage.',
            'status' => 'released', 'decided_by_id' => $people['Alex Morgan']->id, 'decided_at' => $released, 'released_to' => 'PC 4412 Morris', 'release_method' => 'usb', 'released_at' => $released, 'keep_until' => $released->copy()->addDays(CctvRequest::KEEP_DAYS),
        ]);
        CctvRequest::create([
            'requested_by_id' => $people['Tom Achebe']->id, 'reason' => 'incident', 'cameras' => 'Goods in, dock 2',
            'footage_from' => now()->subDays(2)->setTime(14, 0), 'footage_to' => now()->subDays(2)->setTime(14, 30), 'details' => 'A pallet came off the forklift at dock 2. We need to see how it was loaded.', 'status' => 'pending',
        ]);
    }

    private function seedContractorVisits($people): void
    {
        // CleanCo are on site now, insured on record; Jo's electricians were here
        // yesterday and showed their insurance at reception.
        $reception = Tag::where('name', 'Reception')->first();
        $reception?->update(['permissions' => array_values(array_unique([...$reception->permissions ?? [], 'contractors.view', 'contractors.create']))]);
        $alex = $people['Alex Morgan']->id;
        ContractorVisit::create([
            'company' => 'Sparks Electrical', 'contact_name' => 'Jo Price', 'headcount' => 2, 'work' => 'Replacing emergency lights on the stairs', 'building_id' => Building::where('name', 'Building C')->value('id'),
            'host_id' => $people['Derek Lamar']->id, 'rams_checked' => true, 'inducted' => true, 'insurance_seen' => true, 'signed_in_at' => now()->subDay()->setTime(8, 5), 'expected_out_at' => now()->subDay()->setTime(16, 0), 'signed_out_at' => now()->subDay()->setTime(15, 40), 'signed_in_by_id' => $alex,
        ]);
        ContractorVisit::create([
            'company' => 'CleanCo Facilities', 'supplier_id' => Supplier::where('name', 'CleanCo Facilities')->value('id'), 'contact_name' => 'Ellie Shaw', 'headcount' => 3, 'work' => 'Deep clean of the canteen kitchen',
            'location' => 'Canteen', 'host_id' => $people['Priya Natarajan']->id, 'rams_checked' => true, 'inducted' => true, 'insured_until' => today()->addDays(120), 'signed_in_at' => now()->subHours(2), 'expected_out_at' => now()->addHours(4), 'signed_in_by_id' => $alex,
        ]);
    }

    private function seedRollCalls($people): void
    {
        // Last month's drill: everyone out in seven minutes, Sam working from home.
        $reception = Tag::where('name', 'Reception')->first();
        $reception?->update(['permissions' => array_values(array_unique([...$reception->permissions ?? [], 'roll_call.view', 'roll_call.create']))]);
        $started = today()->subMonth()->setTime(11, 0);
        $drill = RollCall::create(['kind' => 'drill', 'started_by_id' => $people['Alex Morgan']->id, 'started_at' => $started, 'finished_at' => $started->copy()->addMinutes(7), 'notes' => 'Everyone out quickly. Stairwell B fire door was propped open; reminded the team.']);
        foreach (['Alex Morgan', 'Derek Lamar', 'Helena Brandt', 'Priya Natarajan', 'Tom Achebe'] as $minute => $name) {
            $drill->entries()->create(['kind' => 'staff', 'user_id' => $people[$name]->id, 'name' => $name, 'detail' => 'In the office', 'status' => 'safe', 'marked_at' => $started->copy()->addMinutes(3 + $minute), 'marked_by_id' => $people['Alex Morgan']->id]);
        }
        $drill->entries()->create(['kind' => 'staff', 'user_id' => $people['Sam Okafor']->id, 'name' => 'Sam Okafor', 'detail' => 'Hasn’t said where they are today', 'status' => 'absent', 'marked_at' => $started->copy()->addMinutes(6), 'marked_by_id' => $people['Alex Morgan']->id]);
    }

    private function seedEvCharging($people): void
    {
        // Three bays; Bay 3 is waiting for a repair.
        $bays = collect([['Bay 1', 'Visitor car park', 7.4, false], ['Bay 2', 'Visitor car park', 7.4, false], ['Bay 3', 'Staff car park', 22, true]])
            ->map(fn (array $bay): EvCharger => EvCharger::create(['name' => $bay[0], 'location' => $bay[1], 'power_kw' => $bay[2], 'out_of_use' => $bay[3]]));
        $bays[0]->bookings()->create(['user_id' => $people['Priya Natarajan']->id, 'starts_at' => today()->setTime(9, 0), 'ends_at' => today()->setTime(12, 0), 'registration' => 'PN21 EVX']);
        $bays[0]->bookings()->create(['user_id' => $people['Sam Okafor']->id, 'starts_at' => today()->setTime(12, 30), 'ends_at' => today()->setTime(15, 30)]);
        $bays[1]->bookings()->create(['user_id' => $people['Helena Brandt']->id, 'starts_at' => today()->addDay()->setTime(8, 30), 'ends_at' => today()->addDay()->setTime(12, 30)]);
    }

    private function seedPenaltyCharges($people): void
    {
        // Tom's loading-bay ticket has two days of discount left; last month's toll is paid.
        $van = Vehicle::where('registration', 'LK70PRN')->first();
        PenaltyCharge::create([
            'vehicle_id' => $van?->id, 'registration' => 'LK70PRN', 'kind' => 'council', 'issuer' => 'Oxford City Council', 'reference' => 'OX40017722', 'issued_on' => today()->subDays(12),
            'offence' => 'Parked in a loading bay during restricted hours', 'location' => 'George Street', 'amount_cents' => 7000, 'discounted_cents' => 3500, 'discount_until' => today()->addDays(2),
            'due_on' => today()->addDays(16), 'driver_id' => $people['Tom Achebe']->id, 'status' => 'open', 'recorded_by_id' => $people['Derek Lamar']->id,
        ]);
        PenaltyCharge::create([
            'vehicle_id' => Vehicle::where('registration', 'YD68TRG')->value('id'), 'registration' => 'YD68TRG', 'kind' => 'toll', 'issuer' => 'Transport for London', 'reference' => 'ULEZ-889120', 'issued_on' => today()->subDays(40),
            'offence' => 'Unpaid ULEZ charge', 'amount_cents' => 18000, 'discounted_cents' => 9000, 'discount_until' => today()->subDays(26), 'driver_id' => $people['Sam Okafor']->id,
            'status' => 'paid', 'paid_on' => today()->subDays(30), 'paid_cents' => 9000, 'recharged' => true, 'notes' => 'Sam forgot to pay the daily charge; deducted from expenses.', 'recorded_by_id' => $people['Derek Lamar']->id,
        ]);
    }

    private function seedDiscrepancies($people): void
    {
        // Short bolts raised with Nordic ten days ago and not answered; damaged gloves credited.
        $nordic = Supplier::where('name', 'Nordic Fixings')->first();
        DeliveryDiscrepancy::create([
            'supplier_id' => $nordic?->id, 'purchase_order_id' => PurchaseOrder::where('supplier_id', $nordic?->id)->value('id'), 'received_on' => today()->subDays(12),
            'kind' => 'short', 'item' => 'M10 anchor bolts, box of 50', 'quantity_expected' => 10, 'quantity_received' => 8, 'value_cents' => 4550,
            'status' => 'raised', 'raised_on' => today()->subDays(10), 'supplier_reference' => 'NF-CASE-118', 'recorded_by_id' => $people['Tom Achebe']->id,
        ]);
        DeliveryDiscrepancy::create([
            'supplier_id' => Supplier::where('name', 'SafeGuard Supplies')->value('id'), 'received_on' => today()->subDays(30), 'kind' => 'damaged',
            'item' => 'Cut-resistant gloves, size 9', 'quantity_expected' => 40, 'quantity_received' => 40, 'value_cents' => 6400, 'details' => 'Two cartons crushed; 16 pairs torn.',
            'status' => 'resolved', 'raised_on' => today()->subDays(29), 'outcome' => 'credit', 'credit_cents' => 2560, 'resolved_on' => today()->subDays(20), 'recorded_by_id' => $people['Sam Okafor']->id,
        ]);
        DeliveryDiscrepancy::create([
            'supplier_id' => Supplier::where('name', 'CleanCo Facilities')->value('id'), 'received_on' => today()->subDay(), 'kind' => 'paperwork',
            'item' => 'Floor cleaner, 5 litre', 'details' => 'No delivery note with the pallet.', 'status' => 'open', 'recorded_by_id' => $people['Tom Achebe']->id,
        ]);
    }

    private function seedSupplierReturns($people): void
    {
        // The crushed gloves went back and were credited; a faulty drill is waiting for Nordic's return number.
        $gloves = DeliveryDiscrepancy::where('item', 'like', 'Cut-resistant gloves%')->first();
        $sent = SupplierReturn::create([
            'supplier_id' => $gloves?->supplier_id ?? Supplier::where('name', 'SafeGuard Supplies')->value('id'), 'delivery_discrepancy_id' => $gloves?->id, 'reason' => 'damaged',
            'status' => 'credited', 'rma_reference' => 'SG-RMA-2291', 'authorised_on' => today()->subDays(28), 'carrier' => 'DPD', 'tracking_number' => '15507781',
            'sent_on' => today()->subDays(27), 'credit_cents' => 2560, 'closed_on' => today()->subDays(20), 'created_by_id' => $people['Sam Okafor']->id,
        ]);
        $sent->lines()->create(['description' => 'Cut-resistant gloves, size 9 (torn)', 'quantity' => 16, 'unit_cents' => 160]);

        $drill = SupplierReturn::create([
            'supplier_id' => Supplier::where('name', 'Nordic Fixings')->value('id'), 'reason' => 'faulty', 'status' => 'requested',
            'notes' => 'Chuck slips under load; bought three weeks ago.', 'created_by_id' => $people['Tom Achebe']->id,
        ]);
        $drill->lines()->create(['description' => 'Cordless hammer drill, 18 V', 'quantity' => 1, 'unit_cents' => 14900]);
    }

    private function seedPackaging($people): void
    {
        // Pallets in with Nordic deliveries, some sent back; Palletways took
        // two roll cages of ours on a collection and haven't brought them back.
        $pallet = PackagingType::create(['name' => 'CHEP pallet', 'deposit_cents' => 800]);
        $cage = PackagingType::create(['name' => 'Roll cage', 'deposit_cents' => 9500]);
        PackagingType::create(['name' => 'Euro crate', 'deposit_cents' => 350]);
        PackagingType::create(['name' => 'Wooden drum', 'is_active' => false]);

        foreach ([
            [$pallet, 'Nordic Fixings', 'in', 6, 40, 'DN 44810'],
            [$pallet, 'Nordic Fixings', 'out', 4, 33, null],
            [$pallet, 'Nordic Fixings', 'in', 3, 5, 'DN 45102'],
            [$cage, 'Palletways', 'out', 2, 75, 'Collection PW-88213'],
        ] as [$type, $counterparty, $direction, $quantity, $daysAgo, $reference]) {
            PackagingMovement::create([
                'packaging_type_id' => $type->id, 'counterparty' => $counterparty, 'direction' => $direction, 'quantity' => $quantity,
                'moved_on' => today()->subDays($daysAgo), 'reference' => $reference, 'recorded_by_id' => $people['Tom Achebe']->id,
            ]);
        }
    }

    private function seedCouriers($people): void
    {
        // Signed contracts waiting to be booked, samples booked with DPD for
        // tomorrow, a drill going back for repair that's been on its way a
        // week, and last week's delivered pack.
        foreach ([
            ['requested_by_id' => $people['Priya Natarajan']->id, 'recipient' => 'Harbour Lane Solicitors', 'address' => "4 Harbour Lane\nBristol", 'postcode' => 'BS1 4QA', 'contents' => 'Signed lease, original copy', 'parcels' => 1, 'service' => 'timed', 'needed_by' => today()->addDays(2), 'status' => 'requested'],
            ['requested_by_id' => $people['Sam Okafor']->id, 'recipient' => 'Nordic Fixings', 'address' => "Unit 7, Kestrel Park\nLeeds", 'postcode' => 'LS10 1RB', 'phone' => '0113 496 0123', 'contents' => 'Sample anchor bolts for testing', 'parcels' => 2, 'weight_kg' => 6.5, 'service' => 'next_day', 'status' => 'booked', 'carrier' => 'dpd', 'tracking_number' => '15501234567890', 'cost_cents' => 1295, 'collection_on' => today()->addDay(), 'booked_by_id' => $people['Tom Achebe']->id],
            ['requested_by_id' => $people['Tom Achebe']->id, 'recipient' => 'ToolCare Repairs', 'address' => "18 Mill Road\nSwindon", 'postcode' => 'SN2 2DD', 'contents' => 'Hammer drill for warranty repair', 'parcels' => 1, 'weight_kg' => 3.2, 'service' => 'standard', 'status' => 'collected', 'carrier' => 'parcelforce', 'tracking_number' => 'PB123456789GB', 'cost_cents' => 899, 'collection_on' => today()->subDays(7), 'booked_by_id' => $people['Tom Achebe']->id],
            ['requested_by_id' => $people['Priya Natarajan']->id, 'recipient' => 'Jo Whitfield', 'address' => "22 Elm Close\nBath", 'postcode' => 'BA2 3HT', 'contents' => 'Starter pack and laptop', 'parcels' => 1, 'weight_kg' => 4, 'service' => 'next_day', 'status' => 'delivered', 'carrier' => 'royal_mail', 'tracking_number' => 'TT123456785GB', 'cost_cents' => 745, 'collection_on' => today()->subDays(9), 'booked_by_id' => $people['Tom Achebe']->id, 'delivered_on' => today()->subDays(8)],
        ] as $booking) {
            CourierBooking::create($booking);
        }
    }

    private function seedYard($people): void
    {
        // Security check trailers in at the gate. One is on Dock 1 being
        // unloaded, one has stood empty for three days waiting for its
        // haulier, and yesterday's outbound load has left.
        $security = Tag::where('name', 'Security')->first();
        $security?->update(['permissions' => array_values(array_unique([...$security->permissions ?? [], 'yard.view', 'yard.create']))]);
        $dock = LoadingDock::where('name', 'Dock 1')->first();
        if ($dock === null) {
            return;
        }

        foreach ([
            ['trailer_number' => 'PW 40217', 'haulier' => 'Palletways', 'purpose' => 'inbound', 'load' => 'loaded', 'seal_number' => '884120', 'loading_dock_id' => $dock->id, 'arrived_at' => now()->subHours(2)],
            ['trailer_number' => 'NF-T09', 'haulier' => 'Nordic Fixings', 'purpose' => 'storage', 'load' => 'empty', 'bay' => 'Y4', 'arrived_at' => now()->subDays(3)->setTime(7, 40), 'notes' => 'Left after delivery; Nordic to collect.'],
            ['trailer_number' => 'GBX 118', 'haulier' => 'GB Express', 'purpose' => 'outbound', 'load' => 'loaded', 'seal_number' => '551903', 'arrived_at' => now()->subDay()->setTime(9, 15), 'departed_at' => now()->subDay()->setTime(15, 5), 'departure_seal' => '551903'],
        ] as $trailer) {
            YardTrailer::create([...$trailer, 'building_id' => $dock->building_id, 'checked_in_by_id' => $people['Alex Morgan']->id, 'checked_out_by_id' => isset($trailer['departed_at']) ? $people['Alex Morgan']->id : null]);
        }
    }

    private function seedStockBatches($people): void
    {
        // Two batches of gloves: one runs out of date in a fortnight.
        $gloves = StockItem::where('sku', 'GLOVE-L')->first();
        $main = Warehouse::where('code', 'MAIN')->first();
        if ($gloves === null || $main === null) {
            return;
        }

        foreach ([['NG-2291', today()->addDays(14), 4], ['NG-2410', today()->addMonths(18), 6]] as [$lot, $expiresOn, $quantity]) {
            $gloves->record('in', $main->id, $quantity, null, "Batch {$lot}", $people['Priya Natarajan']);
            StockBatch::receive($gloves->id, $main->id, $lot, $expiresOn->toDateString(), $quantity, $people['Priya Natarajan']->id);
        }
    }

    private function seedCustomerReturns($people): void
    {
        // A box of anchor bolts on its way back, a faulty filter waiting to
        // be looked at, and last month's unwanted gloves refunded and back on
        // the shelf.
        $bolts = StockItem::where('sku', 'BOLT-M12')->first();
        $filter = StockItem::where('sku', 'FILTER-F7')->first();
        $gloves = StockItem::where('sku', 'GLOVE-L')->first();
        $by = $people['Priya Natarajan']->id;

        CustomerReturn::create(['customer' => 'Greenway Builders', 'order_reference' => 'SO-10442', 'contact' => 'orders@greenway.example', 'reason' => 'wrong', 'item' => 'M12 anchor bolt (BOLT-M12)', 'stock_item_id' => $bolts?->id, 'quantity' => 40, 'details' => 'They ordered M10.', 'status' => 'expected', 'created_by_id' => $by]);
        CustomerReturn::create(['customer' => 'Hillside Clinic', 'reason' => 'faulty', 'item' => 'Air handling filter F7 (FILTER-F7)', 'stock_item_id' => $filter?->id, 'quantity' => 1, 'details' => 'Seal split along one edge.', 'status' => 'received', 'received_on' => today()->subDays(5), 'created_by_id' => $by]);
        CustomerReturn::create(['customer' => 'Riverside Café', 'order_reference' => 'SO-10391', 'reason' => 'unwanted', 'item' => 'Nitrile gloves, large (GLOVE-L)', 'stock_item_id' => $gloves?->id, 'quantity' => 2, 'status' => 'closed', 'received_on' => today()->subDays(20), 'condition' => 'resaleable', 'outcome' => 'refund', 'refund_cents' => 1798, 'restocked_warehouse_id' => Warehouse::where('code', 'MAIN')->value('id'), 'closed_on' => today()->subDays(19), 'created_by_id' => $by, 'inspected_by_id' => $people['Tom Achebe']->id]);
    }

    private function seedPurchaseRequests($people): void
    {
        // A label printer waiting for purchasing, chairs already ordered,
        // and a coffee machine declined.
        $nordic = Supplier::where('name', 'Nordic Fixings')->first();
        PurchaseRequest::create(['requested_by_id' => $people['Tom Achebe']->id, 'item' => 'Thermal label printer', 'quantity' => 1, 'estimate_cents' => 18900, 'needed_by' => today()->addDays(10), 'reason' => 'Goods in still writes pallet labels by hand.', 'link' => 'https://shop.example/label-printer', 'status' => 'pending'])
            ->forceFill(['created_at' => now()->subWeekdays(4)])->save();
        $order = PurchaseOrder::where('status', 'approved')->first();
        PurchaseRequest::create(['requested_by_id' => $people['Sam Okafor']->id, 'item' => 'Ergonomic office chair', 'quantity' => 2, 'estimate_cents' => 46000, 'reason' => 'Two chairs in accounts are broken.', 'supplier_id' => $nordic?->id, 'status' => 'ordered', 'decided_by_id' => $people['Priya Natarajan']->id, 'decided_at' => now()->subDays(6), 'purchase_order_id' => $order?->id]);
        PurchaseRequest::create(['requested_by_id' => $people['Tom Achebe']->id, 'item' => 'Bean-to-cup coffee machine', 'quantity' => 1, 'estimate_cents' => 120000, 'reason' => 'For the warehouse break room.', 'status' => 'declined', 'decided_by_id' => $people['Priya Natarajan']->id, 'decided_at' => now()->subDays(12), 'decision_note' => 'Not in this year’s budget; ask again in April.']);
    }

    private function seedCompanyCards($people): void
    {
        // Tom's card with a hotel to explain and lines already approved, and
        // Derek's van card with fuel waiting for approval.
        $toms = CompanyCard::create(['holder_id' => $people['Tom Achebe']->id, 'name' => 'Visa', 'last_four' => '4421', 'monthly_limit_cents' => 150000]);
        $dereks = CompanyCard::create(['holder_id' => $people['Derek Lamar']->id, 'name' => 'Fuel card', 'last_four' => '7310', 'monthly_limit_cents' => 60000]);
        $by = $people['Priya Natarajan']->id;
        // [card, days ago, paid to, pence, for, kind, status]
        $lines = [
            [$toms, 20, 'Northern Rail', 4680, 'Return to the Leeds depot', 'travel', 'approved'],
            [$toms, 9, 'Premier Inn Leeds', 8900, null, null, 'unexplained'],
            [$toms, 6, 'Screwfix', 2399, null, null, 'unexplained'],
            [$dereks, 4, 'Shell Bath Road', 7212, 'Diesel for VN21 KTE', 'travel', 'explained'],
            [$dereks, 2, 'Shell Bath Road', -500, 'Refund for a car wash that was closed', 'other', 'explained'],
        ];
        foreach ($lines as [$card, $daysAgo, $merchant, $cents, $purpose, $category, $status]) {
            CardTransaction::create([
                'company_card_id' => $card->id, 'spent_on' => today()->subDays($daysAgo), 'merchant' => $merchant, 'amount_cents' => $cents,
                'purpose' => $purpose, 'category' => $category, 'status' => $status, 'added_by_id' => $by,
                'explained_at' => $purpose ? now()->subDays(max(0, $daysAgo - 1)) : null,
                'decided_by_id' => $status === 'approved' ? $by : null, 'decided_at' => $status === 'approved' ? now()->subDays($daysAgo - 3) : null,
            ])->forceFill(['created_at' => now()->subDays(max(0, $daysAgo - 2))])->save();
        }
    }

    private function seedSubscriptions($people): void
    {
        // [name, from, kind, billing, pence, licences, in use, renews in days, renews by itself, notice days, looked after by]
        $subscriptions = [
            ['Office suite', 'Northwind Cloud', 'productivity', 'monthly', 31250, 25, 18, 18, true, 0, 'Alex Morgan'],
            ['Payroll and HR', 'Ledgerline', 'finance', 'annual', 240000, null, null, 260, true, 60, 'Helena Brandt'],
            ['CAD drawing', 'Draftwell', 'design', 'annual', 120000, 3, 3, 36, true, 30, 'Derek Lamar'],
            ['Fleet tracking', 'RouteBeacon', 'operations', 'monthly', 8900, 12, 9, 5, true, 30, 'Sam Okafor'],
        ];
        foreach ($subscriptions as [$name, $vendor, $category, $billing, $cents, $seats, $used, $days, $autoRenews, $notice, $owner]) {
            SoftwareSubscription::create([
                'name' => $name, 'vendor' => $vendor, 'category' => $category, 'billing' => $billing, 'cost_cents' => $cents,
                'seats_total' => $seats, 'seats_used' => $used, 'renews_on' => today()->addDays($days), 'auto_renews' => $autoRenews,
                'notice_days' => $notice, 'owner_id' => $people[$owner]->id, 'status' => 'active',
            ]);
        }
        SoftwareSubscription::create(['name' => 'Old helpdesk', 'vendor' => 'Ticketly', 'category' => 'other', 'billing' => 'monthly', 'cost_cents' => 4500, 'renews_on' => today()->subMonths(2), 'auto_renews' => false, 'notice_days' => 30, 'status' => 'cancelled', 'cancelled_on' => today()->subMonths(2), 'notes' => 'Replaced by Fort Vale tickets.']);
    }

    private function seedInsurance($people): void
    {
        $owner = $people['Priya Natarajan']->id;
        $renews = today()->addDays(40);
        $property = InsurancePolicy::create(['kind' => 'property', 'insurer' => 'Harbour Mutual', 'broker' => 'Keel Brokers', 'policy_number' => 'HM-PROP-2291', 'cover' => 'All buildings, plant and contents at the main site and Building C.', 'starts_on' => $renews->copy()->subYear()->addDay(), 'ends_on' => $renews, 'premium_cents' => 1840000, 'excess_cents' => 100000, 'sum_insured_cents' => 1250000000, 'owner_id' => $owner]);
        InsurancePolicy::create(['kind' => 'employers', 'insurer' => 'Harbour Mutual', 'broker' => 'Keel Brokers', 'policy_number' => 'HM-EL-5530', 'starts_on' => today()->subMonths(4)->startOfMonth(), 'ends_on' => today()->subMonths(4)->startOfMonth()->addYear()->subDay(), 'premium_cents' => 620000, 'sum_insured_cents' => 1000000000, 'owner_id' => $owner]);
        $fleet = InsurancePolicy::create(['kind' => 'motor', 'insurer' => 'Roadwise', 'policy_number' => 'RW-FLT-0917', 'cover' => 'Any driver over 25 with a licence check on file.', 'starts_on' => today()->subMonths(7)->startOfMonth(), 'ends_on' => today()->subMonths(7)->startOfMonth()->addYear()->subDay(), 'premium_cents' => 940000, 'excess_cents' => 50000, 'owner_id' => $people['Sam Okafor']->id]);

        $property->claims()->create(['incident_on' => today()->subDays(52), 'description' => 'Burst pipe in the Building C store flooded two pallets of filters.', 'estimate_cents' => 420000, 'status' => 'submitted', 'claim_reference' => 'HMC-88120', 'submitted_on' => today()->subDays(48), 'recorded_by_id' => $owner]);
        $fleet->claims()->create(['incident_on' => today()->subMonths(3), 'description' => 'Van reversed into a bollard at the Hull depot.', 'estimate_cents' => 180000, 'status' => 'settled', 'claim_reference' => 'RW-C-4471', 'submitted_on' => today()->subMonths(3)->addDays(2), 'settled_cents' => 131000, 'closed_on' => today()->subMonths(2), 'recorded_by_id' => $owner]);
    }

    /**
     * Gifts and hospitality: chocolates just noted, cup final tickets
     * waiting, a declined bottle of whisky not yet given back, and an
     * approved supplier dinner.
     */
    private function seedGifts($people): void
    {
        $supplier = fn (string $name): ?int => Supplier::where('name', $name)->value('id');
        $decider = $people['Alex Morgan']->id;
        // [person, direction, kind, counterparty, supplier, description, pence, days ago, status, decided days ago, note]
        $gifts = [
            ['Tom Achebe', 'received', 'gift', 'CleanCo Facilities, site team', 'CleanCo Facilities', 'Box of chocolates at Christmas', 2500, 3, 'noted', null, null],
            ['Sam Okafor', 'received', 'hospitality', 'Nordic Fixings, Jo Hale', 'Nordic Fixings', 'Two tickets to the cup final', 18000, 2, 'pending', null, null],
            ['Derek Lamar', 'received', 'gift', 'Brightline IT', 'Brightline IT', 'Bottle of single malt', 7000, 14, 'declined', 10, 'They’re bidding for the laptop refresh; please send it back with thanks.'],
            ['Priya Natarajan', 'received', 'hospitality', 'Brightline IT, account manager', 'Brightline IT', 'Dinner after the quarterly review', 9000, 40, 'approved', 38, null],
            ['Helena Brandt', 'given', 'hospitality', 'SafeGuard Supplies', 'SafeGuard Supplies', 'Lunch for their auditors on the site visit', 4500, 20, 'noted', null, null],
        ];

        foreach ($gifts as [$person, $direction, $kind, $counterparty, $from, $description, $pence, $daysAgo, $status, $decidedDaysAgo, $note]) {
            Gift::forceCreate([
                'user_id' => $people[$person]->id, 'direction' => $direction, 'kind' => $kind, 'counterparty' => $counterparty, 'supplier_id' => $supplier($from),
                'description' => $description, 'value_cents' => $pence, 'occurred_on' => today()->subDays($daysAgo), 'status' => $status,
                'decided_by_id' => $decidedDaysAgo === null ? null : $decider, 'decided_at' => $decidedDaysAgo === null ? null : today()->subDays($decidedDaysAgo)->setTime(11, 0), 'decision_note' => $note,
                'created_at' => today()->subDays($daysAgo)->setTime(16, 0),
            ]);
        }
    }

    /**
     * Declarations of interest: Sam's brother-in-law at a supplier (reviewed),
     * Priya's trusteeship waiting for review, and Tom's shares, sold since.
     * Sam and Tom confirmed this year; Priya's confirmation is over a year old.
     */
    private function seedInterests($people): void
    {
        $reviewer = $people['Derek Lamar']->id;
        // [person, kind, party, supplier, details, started days ago, ended days ago, reviewed days ago, review note, declared days ago]
        $declarations = [
            ['Sam Okafor', 'family', 'Nordic Fixings', 'Nordic Fixings', 'My brother-in-law runs their trade counter in Hull.', 1100, null, 60, 'Sam doesn’t approve or book in Nordic Fixings orders; Priya does.', 62],
            ['Priya Natarajan', 'director', 'Riverside Food Bank', null, 'Unpaid trustee. We sometimes give them surplus stock.', 200, null, null, null, 3],
            ['Tom Achebe', 'financial', 'Brightline IT', 'Brightline IT', 'Small shareholding through a stocks and shares ISA.', 900, 100, 300, 'Below the threshold that matters; noted.', 320],
        ];

        foreach ($declarations as [$person, $kind, $party, $supplier, $details, $startedDaysAgo, $endedDaysAgo, $reviewedDaysAgo, $note, $declaredDaysAgo]) {
            InterestDeclaration::forceCreate([
                'user_id' => $people[$person]->id, 'kind' => $kind, 'party' => $party, 'supplier_id' => $supplier === null ? null : Supplier::where('name', $supplier)->value('id'),
                'details' => $details, 'started_on' => today()->subDays($startedDaysAgo), 'ended_on' => $endedDaysAgo === null ? null : today()->subDays($endedDaysAgo),
                'reviewed_by_id' => $reviewedDaysAgo === null ? null : $reviewer, 'reviewed_at' => $reviewedDaysAgo === null ? null : today()->subDays($reviewedDaysAgo)->setTime(10, 30), 'review_note' => $note,
                'created_at' => today()->subDays($declaredDaysAgo)->setTime(9, 0), 'updated_at' => today()->subDays($declaredDaysAgo)->setTime(9, 0),
            ]);
        }

        foreach ([['Sam Okafor', 30, false], ['Tom Achebe', 10, true], ['Priya Natarajan', 400, false]] as [$person, $daysAgo, $nothing]) {
            InterestConfirmation::create(['user_id' => $people[$person]->id, 'confirmed_on' => today()->subDays($daysAgo), 'nothing_to_declare' => $nothing]);
        }
    }

    private function seedDataRequests($people): void
    {
        $officer = $people['Derek Lamar']->id;
        // [kind, from, contact, staff member, details, received days ago, ID asked days ago, ID checked days ago, extended days ago, reason, status, closed days ago, outcome]
        $requests = [
            ['access', 'Jordan Ellis', 'jordan.ellis@example.com', null, 'A copy of the CCTV of my van at the north gate on the 3rd, and any emails about the delivery dispute.', 12, null, null, null, null, 'open', null, null],
            ['erasure', 'Casey Ward', '07700 900123', null, 'Please remove me from your visitor sign-in records and mailing list.', 6, 5, null, null, null, 'open', null, null],
            ['access', 'Former agency driver', 'Via their solicitor', null, 'Every record about me from 2023 to 2025, including timesheets and incident reports.', 40, null, null, 15, 'Records sit in three systems and include footage that needs redacting.', 'open', null, null],
            ['rectification', 'Tom Achebe', null, 'Tom Achebe', 'My home address on the emergency contacts list is out of date.', 50, null, null, null, null, 'done', 48, 'Updated the address and confirmed by email.'],
        ];

        foreach ($requests as [$kind, $from, $contact, $staff, $details, $receivedDaysAgo, $askedDaysAgo, $checkedDaysAgo, $extendedDaysAgo, $reason, $status, $closedDaysAgo, $outcome]) {
            DataRequest::forceCreate([
                'kind' => $kind, 'requester_name' => $from, 'requester_contact' => $contact, 'user_id' => $staff === null ? null : $people[$staff]->id,
                'received_on' => today()->subDays($receivedDaysAgo), 'details' => $details,
                'identity_requested_on' => $askedDaysAgo === null ? null : today()->subDays($askedDaysAgo), 'identity_verified_on' => $checkedDaysAgo === null ? null : today()->subDays($checkedDaysAgo),
                'extended_on' => $extendedDaysAgo === null ? null : today()->subDays($extendedDaysAgo), 'extension_reason' => $reason,
                'assigned_to_id' => $officer, 'status' => $status, 'closed_on' => $closedDaysAgo === null ? null : today()->subDays($closedDaysAgo), 'outcome' => $outcome,
                'logged_by_id' => $officer, 'created_at' => today()->subDays($receivedDaysAgo)->setTime(11, 0), 'updated_at' => today()->subDays($receivedDaysAgo)->setTime(11, 0),
            ]);
        }
    }

    private function seedDataBreaches($people): void
    {
        $handler = $people['Derek Lamar']->id;
        DataBreach::forceCreate([
            'title' => 'Visitor sign-in tablet left unlocked in reception', 'discovered_at' => now()->subHours(20), 'description' => 'The tablet was found unlocked overnight, showing the last week of visitor names and companies.',
            'data_affected' => 'Visitor names, companies and car registrations', 'people_affected' => 85, 'risk' => null, 'status' => 'open', 'reported_by_id' => $people['Tom Achebe']->id,
            'created_at' => now()->subHours(19), 'updated_at' => now()->subHours(19),
        ]);
        DataBreach::forceCreate([
            'title' => 'Payslips sent to the wrong team', 'discovered_at' => today()->subDays(45)->setTime(14, 10), 'description' => 'A batch of payslips was emailed to the warehouse team list instead of individually.',
            'data_affected' => 'Names, salaries and National Insurance numbers', 'people_affected' => 12, 'risk' => 'high', 'contained_at' => today()->subDays(45)->setTime(15, 0),
            'reported_at' => today()->subDays(44)->setTime(11, 20), 'regulator_reference' => 'IC-318204', 'people_told_on' => today()->subDays(44), 'status' => 'closed', 'closed_on' => today()->subDays(20),
            'lessons' => 'Payslips now go through the HR portal only; the team list was removed from the payroll mailbox.', 'reported_by_id' => $people['Helena Brandt']->id, 'handled_by_id' => $handler,
            'created_at' => today()->subDays(45)->setTime(14, 30), 'updated_at' => today()->subDays(20)->setTime(10, 0),
        ]);
        DataBreach::forceCreate([
            'title' => 'Delivery note with a customer’s phone number left on a pallet', 'discovered_at' => today()->subDays(9)->setTime(10, 0), 'description' => 'Found by a driver at another site; no other details on it.',
            'data_affected' => 'One name and phone number', 'people_affected' => 1, 'risk' => 'unlikely', 'risk_reason' => 'A single name and number, recovered the same day by our own driver.',
            'contained_at' => today()->subDays(9)->setTime(10, 30), 'status' => 'open', 'reported_by_id' => $people['Sam Okafor']->id, 'handled_by_id' => $handler,
            'created_at' => today()->subDays(9)->setTime(10, 15), 'updated_at' => today()->subDays(9)->setTime(11, 0),
        ]);
    }

    private function seedRetention($people): void
    {
        // [records, area, months, from, why, disposal, every months, owner, reviewed days ago]
        $rules = [
            ['Payroll records', 'finance', 72, 'the end of the tax year they relate to', 'HMRC can ask for records going back six years.', 'shred', 12, 'Helena Brandt', 200],
            ['Invoices and purchase orders', 'finance', 72, 'the end of the financial year', 'Companies Act and VAT rules.', 'shred', 12, 'Priya Natarajan', 120],
            ['Personnel files', 'employment', 72, 'the person leaving', 'Long enough to defend a tribunal or contract claim.', 'shred', null, 'Helena Brandt', 400],
            ['Unsuccessful job applications', 'employment', 6, 'the decision being sent', 'Covers the window for a discrimination claim.', 'delete', 6, 'Helena Brandt', 90],
            ['Accident book entries', 'health_safety', 36, 'the date of the entry', 'RIDDOR and personal injury claims.', 'shred', null, 'Derek Lamar', 60],
            ['CCTV footage', 'security', 1, 'recording', 'Long enough to investigate an incident; kept longer only when it’s evidence.', 'delete', 1, 'Tom Achebe', 30],
            ['Visitor sign-in records', 'security', 12, 'the visit', null, 'delete', 12, 'Tom Achebe', 380],
        ];

        foreach ($rules as [$record, $category, $months, $from, $reason, $disposal, $every, $owner, $reviewedDaysAgo]) {
            RetentionRule::forceCreate([
                'record' => $record, 'category' => $category, 'keep_months' => $months, 'from_event' => $from, 'reason' => $reason, 'disposal' => $disposal,
                'dispose_every_months' => $every, 'owner_id' => $people[$owner]->id, 'last_reviewed_on' => today()->subDays($reviewedDaysAgo),
                'created_at' => today()->subDays(420), 'updated_at' => today()->subDays($reviewedDaysAgo),
            ]);
        }

        $rule = fn (string $record): int => RetentionRule::where('record', $record)->value('id');
        foreach ([
            ['Payroll records', 300, 'Payroll 2018–19', 'shred', 'SH-77310', 'Helena Brandt', 'Derek Lamar'],
            ['Invoices and purchase orders', 250, 'Purchase ledger 2018–19', 'shred', 'SH-77544', 'Priya Natarajan', null],
            ['Unsuccessful job applications', 200, 'Applications for roles closed before last spring', 'delete', null, 'Helena Brandt', null],
            ['CCTV footage', 40, 'Footage older than 30 days from all cameras', 'delete', null, 'Tom Achebe', null],
        ] as [$record, $daysAgo, $what, $method, $certificate, $by, $witness]) {
            RetentionDisposal::create([
                'retention_rule_id' => $rule($record), 'disposed_on' => today()->subDays($daysAgo), 'what' => $what, 'method' => $method, 'certificate_reference' => $certificate,
                'disposed_by_id' => $people[$by]->id, 'witnessed_by_id' => $witness === null ? null : $people[$witness]->id,
            ]);
        }
    }

    private function seedWhistleblowing($people): void
    {
        $handler = $people['Derek Lamar']->id;
        $named = WhistleblowingReport::forceCreate([
            'reference' => 'WB-K7Q2MX', 'category' => 'fraud', 'summary' => 'Fuel card used at weekends',
            'details' => 'The yard van’s fuel card has been used on most Saturdays this autumn while the van was parked up in the yard.',
            'reporter_id' => $people['Sam Okafor']->id, 'anonymous' => false, 'status' => 'investigating', 'acknowledged_at' => today()->subDays(18)->setTime(9, 15), 'handler_id' => $handler,
            'created_at' => today()->subDays(20)->setTime(16, 40), 'updated_at' => today()->subDays(18)->setTime(9, 15),
        ]);
        WhistleblowingMessage::forceCreate(['whistleblowing_report_id' => $named->id, 'from_reporter' => false, 'user_id' => $handler, 'body' => 'Thank you for raising this. Do you remember roughly which Saturdays?', 'created_at' => today()->subDays(18)->setTime(9, 20), 'updated_at' => today()->subDays(18)->setTime(9, 20)]);
        WhistleblowingMessage::forceCreate(['whistleblowing_report_id' => $named->id, 'from_reporter' => true, 'user_id' => $people['Sam Okafor']->id, 'body' => 'At least the last three in October, and the first one in November.', 'created_at' => today()->subDays(17)->setTime(12, 5), 'updated_at' => today()->subDays(17)->setTime(12, 5)]);

        // Anonymous: no reporter and a code nobody here knows, so it can only be read by handlers.
        WhistleblowingReport::forceCreate([
            'reference' => 'WB-3HV9TN', 'category' => 'safety', 'summary' => 'Guard taken off the cut-off saw',
            'details' => 'The guard on the cut-off saw in the workshop has been left off for over a week because it “slows things down”.',
            'reporter_id' => null, 'anonymous' => true, 'access_code_hash' => Hash::make(WhistleblowingReport::normaliseCode(WhistleblowingReport::newAccessCode())), 'status' => 'received',
            'created_at' => today()->subDays(2)->setTime(21, 10), 'updated_at' => today()->subDays(2)->setTime(21, 10),
        ]);
    }

    private function seedComplaints($people): void
    {
        $owner = $people['Priya Natarajan']->id;
        // [from, contact, received days ago, channel, about, summary, details, acknowledged days ago, status, outcome, response, remedy, resolved days ago, escalated days ago, note]
        $complaints = [
            ['Harbour Café', 'orders@harbour.example', 3, 'email', 'delivery', 'Pallet left out in the rain', 'The driver left the pallet outside the back door; half the boxes were soaked through.', 2, 'open', null, null, null, null, null, null],
            ['Mr D. Price', '01632 960 112', 1, 'phone', 'staff', 'Driver blocked his driveway', 'Says one of our vans parked across his drive for 40 minutes on Tuesday morning.', null, 'open', null, null, null, null, null, null],
            ['Greenway Builders', 'accounts@greenway.example', 40, 'letter', 'billing', 'Charged twice for one order', 'Invoice 4471 was paid and then taken again by direct debit.', 39, 'resolved', 'upheld', 'Refunded the second payment and apologised; the duplicate direct debit run has been fixed.', 31200, 30, null, null],
            ['Ms K. Osei', 'k.osei@example.com', 60, 'web', 'service', 'Waited a week for a call back', 'Asked twice for a call back about a damaged item and heard nothing for a week.', 58, 'escalated', 'partly', 'Apologised for the delay and offered a replacement.', 2500, null, 12, 'Wants a refund rather than a replacement.'],
        ];

        foreach ($complaints as [$from, $contact, $receivedDaysAgo, $channel, $category, $summary, $details, $acknowledgedDaysAgo, $status, $outcome, $response, $remedy, $resolvedDaysAgo, $escalatedDaysAgo, $note]) {
            Complaint::forceCreate([
                'complainant' => $from, 'contact' => $contact, 'received_on' => today()->subDays($receivedDaysAgo), 'channel' => $channel, 'category' => $category, 'summary' => $summary, 'details' => $details,
                'owner_id' => $owner, 'acknowledged_on' => $acknowledgedDaysAgo === null ? null : today()->subDays($acknowledgedDaysAgo), 'status' => $status,
                'escalated_on' => $escalatedDaysAgo === null ? null : today()->subDays($escalatedDaysAgo), 'escalation_note' => $note,
                'outcome' => $outcome, 'response' => $response, 'remedy_cents' => $remedy, 'resolved_on' => $resolvedDaysAgo === null ? null : today()->subDays($resolvedDaysAgo),
                'logged_by_id' => $people['Tom Achebe']->id, 'created_at' => today()->subDays($receivedDaysAgo)->setTime(10, 0), 'updated_at' => today()->subDays($receivedDaysAgo)->setTime(10, 0),
            ]);
        }
    }

    private function seedAudits($people): void
    {
        $lead = $people['Derek Lamar']->id;
        $goodsIn = Audit::forceCreate([
            'title' => 'Goods-in and receiving', 'standard' => 'ISO 9001 clause 8.6', 'scope' => 'Booking in, checks against the purchase order, and recording discrepancies.',
            'lead_auditor_id' => $lead, 'planned_on' => today()->subDays(35), 'done_on' => today()->subDays(34), 'status' => 'done',
            'summary' => 'Sampled 20 deliveries across both warehouses. Checks were done well on the day shift; nights skipped them twice.',
        ]);
        foreach ([
            ['major', 'Two deliveries on nights were booked in without checking them against the order.', 'Priya Natarajan', 10, null, null],
            ['minor', 'The discrepancy form wasn’t used for a short delivery; it was noted on the paperwork instead.', 'Sam Okafor', -7, 5, 'Sam briefed the night team; the form is now on the goods-in desk.'],
            ['opportunity', 'Photos of damaged goods could go straight onto the delivery record.', null, null, null, null],
        ] as [$kind, $description, $owner, $dueInDays, $closedDaysAgo, $note]) {
            AuditFinding::create([
                'audit_id' => $goodsIn->id, 'kind' => $kind, 'description' => $description, 'owner_id' => $owner === null ? null : $people[$owner]->id,
                'due_on' => $dueInDays === null ? null : today()->addDays($dueInDays), 'closed_on' => $closedDaysAgo === null ? null : today()->subDays($closedDaysAgo),
                'closure_note' => $note, 'closed_by_id' => $closedDaysAgo === null ? null : $people[$owner]->id,
            ]);
        }

        foreach ([['Key register and access cards', 'Site security procedure', 12], ['Training records for forklift drivers', 'ISO 45001 clause 7.2', 40], ['Purchasing approvals', 'Finance procedure FP-03', -3]] as [$title, $standard, $inDays]) {
            Audit::forceCreate(['title' => $title, 'standard' => $standard, 'lead_auditor_id' => $lead, 'planned_on' => today()->addDays($inDays), 'status' => 'planned']);
        }
    }

    private function seedLegalRegister($people): void
    {
        $derek = $people['Derek Lamar']->id;
        // [title, area, how it applies, owner, months, [[days ago, result, note]]]
        $requirements = [
            ['Health and Safety at Work etc. Act 1974', 'health_safety', 'General duties to staff, contractors and visitors: risk assessments, training, safe equipment and consultation.', 'Derek Lamar', 12, [[400, 'compliant', null], [35, 'compliant', 'Reviewed against the audit programme and incident log.']]],
            ['Regulatory Reform (Fire Safety) Order 2005', 'fire', 'Fire risk assessments for each building, alarms, emergency lighting, fire doors, drills and trained wardens.', 'Tom Achebe', 12, [[90, 'partly', 'Two fire doors in Building C failed inspection; repairs booked.']]],
            ['Control of Substances Hazardous to Health Regulations 2002', 'health_safety', 'Cleaning chemicals, diesel and battery acid: assessments, data sheets, PPE and health surveillance.', 'Derek Lamar', 12, [[380, 'compliant', null]]],
            ['Lifting Operations and Lifting Equipment Regulations 1998', 'health_safety', 'Forklifts, pallet trucks and the dock leveller: thorough examinations every 6 or 12 months.', 'Sam Okafor', 6, [[60, 'compliant', 'All examination reports in date.']]],
            ['UK GDPR and the Data Protection Act 2018', 'data', 'Staff, visitor and customer data: privacy notices, data requests within a month, breaches reported within 72 hours.', 'Derek Lamar', 12, []],
            ['Working Time Regulations 1998', 'employment', 'Rest breaks, the 48-hour average week and night work for shift staff.', 'Helena Brandt', 12, [[200, 'compliant', null]]],
        ];

        foreach ($requirements as [$title, $area, $how, $owner, $months, $evaluations]) {
            $requirement = LegalRequirement::forceCreate(['title' => $title, 'area' => $area, 'applies_how' => $how, 'owner_id' => $people[$owner]->id, 'evaluate_every_months' => $months, 'created_at' => today()->subDays(420), 'updated_at' => today()->subDays(420)]);
            foreach ($evaluations as [$daysAgo, $result, $note]) {
                LegalEvaluation::create(['legal_requirement_id' => $requirement->id, 'evaluated_on' => today()->subDays($daysAgo), 'result' => $result, 'note' => $note, 'evaluated_by_id' => $derek]);
            }
        }
    }

    private function seedContinuity($people): void
    {
        // [title, scenario, owner, recovery hours, first steps, contacts, fallback, months, [[days ago, kind, result, recovered in, notes, lessons, tested by]]]
        $plans = [
            ['Loss of the warehouse management system', 'The WMS is down or unreachable: no picking lists, no stock locations, no dispatch labels.', 'Sam Okafor', 4, "1. Call the IT on-call number and log a P1 ticket.\n2. Switch picking to the printed location list from last night's export.\n3. Hand-write dispatch notes from the order book; key them in once the system is back.", 'IT on-call 0161 555 0100; WMS supplier support 0800 555 0199', 'Paper picking from the nightly export in the shift office.', 6, [[200, 'desk', 'passed', null, 'Talked through with both shift leads.', null, 'Sam Okafor'], [20, 'live', 'issues', 6, 'Ran a two-hour paper-picking drill on the late shift.', 'Last night’s export was missing aisle 14; add it to the export job.', 'Sam Okafor']]],
            ['Fire or flood closes Building A', 'Building A can’t be used for a day or more after a fire, flood or structural problem.', 'Tom Achebe', 48, "1. Account for everyone at the assembly point.\n2. Tell customers with orders due in the next 48 hours.\n3. Move dispatch to Building C’s dock.", 'Facilities 0161 555 0123; insurer claims line 0800 555 0147', 'Building C dock and the overflow yard.', 12, [[300, 'walkthrough', 'passed', null, 'Walked the route to Building C with the dispatch team.', null, 'Tom Achebe']]],
            ['Loss of mains power', 'A power cut longer than the UPS lasts, across the site.', 'Derek Lamar', 2, "1. Check the generator has started; if not, call the generator contractor.\n2. Shut down non-essential equipment.\n3. Move the chillers to generator supply.", 'DNO power cut line 105; generator contractor 0161 555 0177', 'Generator for the chillers, server room and emergency lighting.', 12, []],
        ];

        foreach ($plans as [$title, $scenario, $owner, $hours, $steps, $contacts, $fallback, $months, $exercises]) {
            $plan = ContinuityPlan::forceCreate(['title' => $title, 'scenario' => $scenario, 'owner_id' => $people[$owner]->id, 'recovery_hours' => $hours, 'first_steps' => $steps, 'contacts' => $contacts, 'fallback' => $fallback, 'test_every_months' => $months, 'created_at' => today()->subDays(400), 'updated_at' => today()->subDays(400)]);
            foreach ($exercises as [$daysAgo, $kind, $result, $recoveredIn, $notes, $lessons, $testedBy]) {
                ContinuityExercise::create(['continuity_plan_id' => $plan->id, 'tested_on' => today()->subDays($daysAgo), 'kind' => $kind, 'result' => $result, 'recovered_in_hours' => $recoveredIn, 'notes' => $notes, 'lessons' => $lessons, 'tested_by_id' => $people[$testedBy]->id]);
            }
        }
    }

    private function seedChanges($people): void
    {
        $sam = $people['Sam Okafor']->id;
        $alex = $people['Alex Morgan']->id;
        $base = ['description' => 'See the vendor notes attached to the ticket.', 'requested_by_id' => $sam];
        // [title, system, kind, risk, reason, impact, rollback, starts (days from today, hour), hours, status, outcome note]
        $changes = [
            ['Replace the core switch in the server room', 'Network', 'normal', 'high', 'The old switch is out of support.', 'Whole site offline for up to an hour.', 'Re-patch to the old switch, kept racked until Monday.', [-12, 6], 2, 'done', null],
            ['Move email to the new spam filter', 'Email', 'normal', 'medium', 'The current filter licence ends this month.', 'Mail may be delayed by 15 minutes.', 'Point the MX records back at the old filter.', [-5, 19], 1, 'rolled_back', 'Mail from two customers bounced; switched back and raised it with the vendor.'],
            ['Patch the warehouse scanners', 'WMS', 'standard', 'low', 'Monthly security patches.', 'Each scanner restarts once.', null, [2, 6], 1, 'approved', null],
            ['Upgrade the WMS to version 12', 'WMS', 'normal', 'high', 'Version 11 support ends in March.', 'No picking for up to 3 hours; paper fallback.', 'Restore the database snapshot and the old application server.', [9, 5], 4, 'pending', null],
        ];

        foreach ($changes as [$title, $system, $kind, $risk, $reason, $impact, $rollback, [$days, $hour], $hours, $status, $note]) {
            $starts = today()->addDays($days)->setTime($hour, 0);
            ChangeRequest::forceCreate([...$base, 'title' => $title, 'system' => $system, 'kind' => $kind, 'risk' => $risk, 'reason' => $reason, 'impact' => $impact, 'rollback_plan' => $rollback,
                'starts_at' => $starts, 'ends_at' => $starts->copy()->addHours($hours), 'status' => $status,
                'decided_by_id' => in_array($status, ['pending'], true) || $kind === 'standard' ? null : $alex, 'decided_at' => $status === 'pending' ? null : $starts->copy()->subDays(3),
                'closed_at' => in_array($status, ['done', 'rolled_back'], true) ? $starts->copy()->addHours($hours) : null, 'outcome_note' => $note,
                'created_at' => $starts->copy()->subDays(5), 'updated_at' => $starts->copy()->subDays(3)]);
        }
    }

    private function seedAccessReviews($people): void
    {
        $sam = $people['Sam Okafor']->id;
        $accounts = [
            ['alex.morgan@fortvale.test', 'Approver', 'keep'],
            ['derek.lamar@fortvale.test', 'Read only', 'keep'],
            ['priya.natarajan@fortvale.test', 'Admin', 'change', 'Only needs to raise orders, not approve them.'],
            ['j.whitfield@fortvale.test', 'Read only', 'remove', 'Contractor; finished in October.'],
            ['svc-bank-feed', 'API', 'keep'],
        ];

        $done = AccessReview::forceCreate(['system' => 'Finance system', 'reviewer_id' => $people['Alex Morgan']->id, 'due_on' => today()->subMonths(6)->addDays(5), 'repeat_every_months' => 6, 'status' => 'done', 'completed_on' => today()->subMonths(6), 'summary' => 'One contractor account removed, one admin reduced.', 'created_by_id' => $sam, 'created_at' => today()->subMonths(6)->subWeeks(2), 'updated_at' => today()->subMonths(6)]);
        foreach ($accounts as $account) {
            $done->entries()->create(['account' => $account[0], 'access' => $account[1], 'user_id' => User::where('email', $account[0])->value('id'), 'decision' => $account[2], 'note' => $account[3] ?? null, 'decided_at' => today()->subMonths(6)->subDays(3), 'actioned_at' => $account[2] === 'keep' ? null : today()->subMonths(6)->subDay(), 'actioned_by_id' => $account[2] === 'keep' ? null : $sam]);
        }

        $open = AccessReview::forceCreate(['system' => 'Finance system', 'reviewer_id' => $people['Alex Morgan']->id, 'due_on' => today()->addDays(5), 'repeat_every_months' => 6, 'status' => 'open', 'created_by_id' => $sam, 'created_at' => today()->subMonths(6), 'updated_at' => today()->subMonths(6)]);
        foreach ([['alex.morgan@fortvale.test', 'Approver', 'keep'], ['derek.lamar@fortvale.test', 'Read only', null], ['priya.natarajan@fortvale.test', 'Raise orders', null], ['svc-bank-feed', 'API', null]] as [$account, $access, $decision]) {
            $open->entries()->create(['account' => $account, 'access' => $access, 'user_id' => User::where('email', $account)->value('id'), 'decision' => $decision, 'decided_at' => $decision ? today()->subDay() : null]);
        }

        $drive = AccessReview::forceCreate(['system' => 'Shared drive: HR', 'reviewer_id' => $people['Helena Brandt']->id, 'due_on' => today()->subDays(3), 'status' => 'open', 'created_by_id' => $sam, 'created_at' => today()->subWeeks(3), 'updated_at' => today()->subWeeks(3)]);
        foreach ([['helena.brandt@fortvale.test', 'Full control'], ['tom.achebe@fortvale.test', 'Read only'], ['Everyone', 'List folders']] as [$account, $access]) {
            $drive->entries()->create(['account' => $account, 'access' => $access, 'user_id' => User::where('email', $account)->value('id')]);
        }
    }

    private function seedRenewals($people): void
    {
        $sam = $people['Sam Okafor']->id;
        // [kind, name, provider, days until it runs out, renews by itself, used for, [[days ago renewed, years]]]
        $renewals = [
            ['domain', 'fortvale.co.uk', 'Gandi', 210, true, 'Website and email', [[155, 1]]],
            ['domain', 'fortvale-logistics.com', 'Gandi', 19, false, 'Redirects to the main site', []],
            ['certificate', '*.fortvale.co.uk', 'Sectigo', 64, false, 'Website, intranet and the WMS', [[301, 1]]],
            ['certificate', 'vpn.fortvale.co.uk', 'Let’s Encrypt', 6, true, 'Remote access VPN', []],
            ['code_signing', 'Fortvale Ltd', 'DigiCert', 330, false, 'Signing the scanner app', []],
        ];

        foreach ($renewals as [$kind, $name, $provider, $days, $auto, $usedFor, $logs]) {
            $renewal = ItRenewal::forceCreate(['kind' => $kind, 'name' => $name, 'provider' => $provider, 'expires_on' => today()->addDays($days), 'auto_renews' => $auto, 'owner_id' => $sam, 'used_for' => $usedFor, 'status' => 'active', 'created_at' => today()->subYear(), 'updated_at' => today()->subYear()]);
            foreach ($logs as [$daysAgo, $years]) {
                $renewal->logs()->create(['renewed_on' => today()->subDays($daysAgo), 'previous_expires_on' => today()->addDays($days)->subYears($years), 'expires_on' => today()->addDays($days), 'renewed_by_id' => $sam]);
            }
        }
        ItRenewal::forceCreate(['kind' => 'domain', 'name' => 'fortvale-events.co.uk', 'provider' => 'Gandi', 'expires_on' => today()->subMonths(2), 'owner_id' => $sam, 'status' => 'retired', 'retired_on' => today()->subMonths(3), 'retired_reason' => 'The events site was folded into the main website.']);
    }

    private function seedBackups($people): void
    {
        $sam = $people['Sam Okafor']->id;
        // [name, covers, destination, frequency, off site, restore every months, [[days ago, kind, result, minutes, notes]]]
        $jobs = [
            ['WMS database', 'Stock, orders, locations and pick history', 'Cloud storage (London region)', 'daily', true, 3, [[2, 'backup', 'ok', null, null], [9, 'backup', 'ok', null, null], [40, 'restore', 'ok', 42, 'Restored to the test server; spot-checked 20 orders.']]],
            ['File server', 'Shared drives and home folders', 'NAS in the server room', 'daily', false, 6, [[3, 'backup', 'failed', null, 'Two nights missed: the NAS was full. Old snapshots pruned; watching it.'], [10, 'backup', 'ok', null, null], [200, 'restore', 'ok', 15, 'Restored a deleted folder for Finance.']]],
            ['Email archive', 'Mailboxes and the journal', 'Vendor archive service', 'weekly', true, 12, [[20, 'backup', 'ok', null, null]]],
            ['Finance system', 'Ledgers, invoices and bank feeds', 'Cloud storage (London region)', 'daily', true, 3, [[5, 'backup', 'ok', null, null], [95, 'restore', 'ok', 60, 'Year-end restore test with the finance team.']]],
        ];

        foreach ($jobs as [$name, $covers, $destination, $frequency, $offsite, $months, $checks]) {
            $job = BackupJob::forceCreate(['name' => $name, 'covers' => $covers, 'destination' => $destination, 'frequency' => $frequency, 'offsite' => $offsite, 'restore_test_every_months' => $months, 'owner_id' => $sam, 'status' => 'active', 'created_at' => today()->subYear(), 'updated_at' => today()->subYear()]);
            foreach ($checks as [$daysAgo, $kind, $result, $minutes, $notes]) {
                $job->checks()->create(['checked_on' => today()->subDays($daysAgo), 'kind' => $kind, 'result' => $result, 'restore_minutes' => $minutes, 'notes' => $notes, 'checked_by_id' => $sam]);
            }
        }
    }

    private function seedOutages($people): void
    {
        $sam = $people['Sam Okafor']->id;
        // [service, impact, summary, started hours ago, lasted minutes (null = still going), cause, reported by, [[minutes after start, update]]]
        $outages = [
            ['WMS', 'degraded', 'Scanners slow to confirm picks; pages take 10+ seconds.', 2, null, null, 'Priya Natarajan', [[20, 'Database server under heavy load from the month-end report. Moving the report to tonight.']]],
            ['Email', 'down', 'Can’t send or receive; Outlook says disconnected.', 26, 95, 'Mail provider outage in the London region. Their status page confirmed it; nothing to fix our side.', 'Tom Achebe', [[15, 'Provider has confirmed a regional issue. No action needed our side.'], [80, 'Mail flowing again; queued messages arriving now.']]],
            ['VPN', 'down', 'Remote staff can’t connect.', 24 * 9, 40, 'Expired certificate on the VPN gateway. Renewed and added to Domains and certificates.', 'Sam Okafor', []],
            ['Printers (first floor)', 'down', 'Nothing prints from the first floor.', 24 * 16, 5, 'Turned out to be one jammed printer, not an outage.', 'Derek Lamar', []],
        ];

        foreach ($outages as [$service, $impact, $summary, $hoursAgo, $lasted, $cause, $reporter, $updates]) {
            $started = now()->subHours($hoursAgo)->startOfMinute();
            $status = $lasted === null ? 'open' : (str_starts_with((string) $cause, 'Turned out') ? 'dismissed' : 'resolved');
            $outage = ServiceOutage::forceCreate([
                'service' => $service, 'impact' => $impact, 'initial_impact' => $impact, 'summary' => $summary, 'started_at' => $started,
                'resolved_at' => $lasted === null ? null : $started->copy()->addMinutes($lasted), 'cause' => $cause, 'status' => $status,
                'open_key' => ServiceOutage::openKeyFor($status === 'open' ? $service : null),
                'reported_by_id' => $people[$reporter]->id, 'created_at' => $started, 'updated_at' => $started,
            ]);
            foreach ($updates as [$after, $body]) {
                $at = $started->copy()->addMinutes($after);
                ServiceOutageUpdate::forceCreate(['service_outage_id' => $outage->id, 'body' => $body, 'impact' => $impact, 'posted_by_id' => $sam, 'created_at' => $at, 'updated_at' => $at]);
            }
        }
    }

    private function seedFgas($people): void
    {
        $office = Building::where('name', 'Building C')->value('id');
        $warehouse = Building::where('name', 'Warehouse B')->value('id');
        $engineer = 'CoolAir Services (F-gas cert. 4127)';
        // [ref, name, building, where, refrigerant, kg, leak detection, [[days ago, leak, repaired, refilled kg, notes]]]
        $units = [
            ['AC 1', 'Server room air conditioning', $office, 'Server room', 'R410A', 4.2, false, [[340, false, false, null, null]]],
            ['AC 2', 'Office VRF system', $office, 'Roof plant', 'R410A', 28.0, true, [[400, false, false, null, null], [45, true, true, 3.5, 'Flare joint on the second-floor branch box; remade and pressure tested.']]],
            ['CH 1', 'Cold store chiller', $warehouse, 'Plant room', 'R404A', 14.0, false, [[400, true, true, 2.0, 'Leaking Schrader valve core; replaced.'], [370, false, false, null, 'Follow-up check after the valve repair.'], [200, false, false, null, null]]],
            ['HP 1', 'Canteen heat pump', $office, 'Canteen', 'R32', 2.5, false, []],
        ];
        foreach ($units as [$reference, $name, $building, $where, $refrigerant, $kg, $detection, $checks]) {
            $unit = FgasUnit::create(['reference' => $reference, 'name' => $name, 'building_id' => $building, 'location' => $where, 'refrigerant' => $refrigerant, 'gwp' => FgasUnit::REFRIGERANTS[$refrigerant], 'charge_kg' => $kg, 'has_leak_detection' => $detection]);
            foreach ($checks as [$daysAgo, $leak, $repaired, $refilled, $notes]) {
                $unit->checks()->create(['checked_on' => today()->subDays($daysAgo), 'engineer' => $engineer, 'leak_found' => $leak, 'repaired' => $repaired, 'refilled_kg' => $refilled, 'refrigerant' => $unit->refrigerant, 'gwp' => $unit->gwp, 'notes' => $notes, 'user_id' => $people['Tom Achebe']->id]);
            }
        }
    }

    private function seedPressureSystems($people): void
    {
        $workshop = Building::where('name', 'Workshop')->value('id');
        $examiner = 'Sentinel Engineering Inspection';
        // [ref, name, kind, building, where, bar, scheme ref, months, [[days ago, result, repairs by (days from exam), repaired (days ago), findings]]]
        $systems = [
            ['PS 1', 'Workshop compressor and receiver', 'compressor', $workshop, 'Compressor room', 10.0, 'WSE-PS1-03', 26, [[700, 'safe', null, null, null], [20, 'repairs', 60, null, 'Receiver drain valve seized; replace within 60 days. Safe to use meanwhile.']]],
            ['PS 2', 'Lab autoclave', 'autoclave', Building::where('name', 'Radiation lab')->value('id'), 'Prep room', 2.2, 'WSE-PS2-01', 14, [[410, 'safe', null, null, null]]],
            ['PS 3', 'Power house steam boiler', 'boiler', Building::where('name', 'Power house')->value('id'), 'Boiler house', 12.0, 'WSE-PS3-02', 14, [[300, 'safe', null, null, null], [12, 'unsafe', null, null, 'Safety valve lifts well above its set pressure. Isolated and tagged out until the valve is replaced and re-tested.']]],
            ['PS 4', 'Tyre bay compressor', 'compressor', Building::where('name', 'Gatehouse')->value('id'), 'Tyre bay', 8.0, null, 26, []],
        ];
        foreach ($systems as [$reference, $name, $kind, $building, $where, $bar, $scheme, $months, $exams]) {
            $system = PressureSystem::create([
                'reference' => $reference, 'name' => $name, 'kind' => $kind, 'building_id' => $building, 'location' => $where, 'safe_limit_bar' => $bar,
                'scheme_ref' => $scheme, 'scheme_by' => $scheme ? $examiner : null, 'scheme_on' => $scheme ? today()->subYears(3) : null, 'exam_months' => $months,
            ]);
            foreach ($exams as [$daysAgo, $result, $repairsIn, $repairedAgo, $findings]) {
                $system->examinations()->create([
                    'examined_on' => today()->subDays($daysAgo), 'examiner' => $examiner, 'result' => $result, 'findings' => $findings, 'user_id' => $people['Tom Achebe']->id,
                    'repairs_by' => $repairsIn ? today()->subDays($daysAgo)->addDays($repairsIn) : null, 'repairs_done_on' => $repairedAgo ? today()->subDays($repairedAgo) : null,
                ]);
            }
        }
    }
}
