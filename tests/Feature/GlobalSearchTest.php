<?php

namespace Tests\Feature;

use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\AsbestosItem;
use App\Models\Audit;
use App\Models\BackupJob;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\CctvRequest;
use App\Models\ChangeRequest;
use App\Models\CompanyCard;
use App\Models\CompanyEvent;
use App\Models\Complaint;
use App\Models\ContinuityPlan;
use App\Models\ContractorVisit;
use App\Models\CourierBooking;
use App\Models\CustomerReturn;
use App\Models\DataBreach;
use App\Models\DataRequest;
use App\Models\Defibrillator;
use App\Models\DeliveryDiscrepancy;
use App\Models\Desk;
use App\Models\DockBooking;
use App\Models\DrivingLicenceCheck;
use App\Models\EmergencyLight;
use App\Models\EvacuationPlan;
use App\Models\FgasUnit;
use App\Models\FireDoor;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\Fridge;
use App\Models\Gift;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\InsurancePolicy;
use App\Models\InterestDeclaration;
use App\Models\ItRenewal;
use App\Models\KbArticle;
use App\Models\Ladder;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\LoadingDock;
use App\Models\Locker;
use App\Models\LockerBank;
use App\Models\Meeting;
use App\Models\Parcel;
use App\Models\ParkingPermit;
use App\Models\PatAppliance;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PolicyDocument;
use App\Models\PressureSystem;
use App\Models\Probation;
use App\Models\PurchaseRequest;
use App\Models\RackingRun;
use App\Models\RetentionRule;
use App\Models\SafetyRole;
use App\Models\SafetyStation;
use App\Models\ServiceOutage;
use App\Models\SiteInduction;
use App\Models\SiteKey;
use App\Models\SoftwareSubscription;
use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\Substance;
use App\Models\Suggestion;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\SupplyRequest;
use App\Models\Tag;
use App\Models\ToolboxTalk;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Models\WaterOutlet;
use App\Models\WhistleblowingReport;
use App\Models\WorkPermit;
use App\Models\YardTrailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_records_across_registers(): void
    {
        $me = User::factory()->withPermissions('keys.view', 'parking.view', 'work_permits.view', 'fleet.view', 'policies.view', 'policies.edit')->create();
        $key = SiteKey::factory()->create(['code' => 'K-101', 'opens' => 'Compressor house']);
        ParkingPermit::factory()->create(['registration' => 'LK70PRN', 'vehicle' => 'Blue Golf']);
        $permit = WorkPermit::factory()->create(['title' => 'Repair the compressor guard']);
        $van = Vehicle::factory()->create(['registration' => 'YD68TRG', 'make_model' => 'VW Caddy']);
        $policy = new PolicyDocument(['title' => 'Noise at work']);
        $policy->publish('Wear ear defenders near the compressor.', null, $me);

        $response = $this->actingAs($me)->getJson(route('find', ['q' => 'compressor']))->assertOk();
        $this->assertSame(['Keys', 'Permits to work', 'Policies'], array_column($response->json('groups'), 'label'));
        $this->assertSame(route('keys.show', $key), $response->json('groups.0.items.0.url'));
        $this->assertSame("{$permit->reference()} Repair the compressor guard", $response->json('groups.1.items.0.title'));

        $this->getJson(route('find', ['q' => 'lk70 prn']))->assertJsonPath('groups.0.label', 'Parking permits')->assertJsonPath('groups.0.items.0.title', 'LK70PRN');
        $this->getJson(route('find', ['q' => 'yd68 trg']))->assertJsonPath('groups.0.items.0.url', route('fleet.show', $van));
        $this->getJson(route('find', ['q' => $permit->reference()]))->assertJsonPath('groups.0.items.0.url', route('permits.show', $permit));
        $this->getJson(route('find', ['q' => 'c']))->assertExactJson(['groups' => []]);

        $this->get(route('find', ['q' => 'caddy']))->assertOk()->assertSee('VW Caddy')->assertSee('Fleet');
        $this->get(route('find', ['q' => 'nothing like this']))->assertOk()->assertSee('Nothing found for “nothing like this”.', false);
    }

    public function test_search_only_covers_registers_and_policies_the_person_may_see(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $security = Tag::factory()->create(['name' => 'Security']);
        $author = User::factory()->create();
        $guardsOnly = new PolicyDocument(['title' => 'Gate procedure', 'tag_id' => $security->id]);
        $guardsOnly->publish('Check every lorry at the gate.', null, $author);
        $everyone = new PolicyDocument(['title' => 'Gate etiquette']);
        $everyone->publish('Say hello at the gate.', null, $author);
        SiteKey::factory()->create(['code' => 'GATE-1', 'opens' => 'Gate padlock']);

        $clerk = User::factory()->withPermissions('policies.view')->create();
        $groups = $this->actingAs($clerk)->getJson(route('find', ['q' => 'gate']))->assertOk()->json('groups');
        $this->assertSame(['Policies'], array_column($groups, 'label'));
        $this->assertSame(['Gate etiquette'], array_column($groups[0]['items'], 'title'));
    }

    public function test_search_finds_post_lockers_and_substances(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $priya = User::factory()->create(['name' => 'Priya Shah']);
        $bank = LockerBank::create(['name' => 'Changing room B', 'location' => 'Building C', 'prefix' => 'B']);
        Locker::create(['locker_bank_id' => $bank->id, 'number' => 12, 'user_id' => $priya->id, 'assigned_on' => today()]);
        Parcel::create(['user_id' => $priya->id, 'size' => 'small', 'sender' => 'Screwfix', 'tracking' => 'DPD123', 'received_at' => now()]);
        $bleach = Substance::factory()->create(['name' => 'Thick bleach', 'archived_at' => null]);
        Substance::factory()->create(['name' => 'Old bleach', 'archived_at' => now()]);

        $reception = User::factory()->withPermissions('mailroom.view', 'lockers.view', 'substances.view')->create();
        $groups = $this->actingAs($reception)->getJson(route('find', ['q' => 'priya']))->assertOk()->json('groups');
        $this->assertSame(['Post', 'Lockers'], array_column($groups, 'label'));
        $this->assertSame('Priya Shah: Small parcel from Screwfix', $groups[0]['items'][0]['title']);
        $this->assertSame(route('mailroom.index', ['q' => 'DPD123', 'tab' => 'waiting']), $groups[0]['items'][0]['url']);
        $this->assertSame('Changing room B · Priya Shah', $groups[1]['items'][0]['detail']);

        $this->getJson(route('find', ['q' => 'b-12']))->assertJsonPath('groups.0.items.0.title', 'Locker B-12')->assertJsonPath('groups.0.items.0.url', route('lockers.show', $bank));
        $this->getJson(route('find', ['q' => 'bleach']))->assertJsonCount(1, 'groups.0.items')->assertJsonPath('groups.0.items.0.url', route('substances.show', $bleach));

        $this->actingAs(User::factory()->withPermissions('substances.view')->create())
            ->getJson(route('find', ['q' => 'priya']))->assertExactJson(['groups' => []]);
    }

    public function test_search_finds_inductions_water_outlets_and_suggestions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Okafor Electrical', 'inducted_on' => today(), 'expires_on' => today()->addYear()]);
        SiteInduction::create(['user_id' => $sam->id, 'inducted_on' => today()->subYears(2), 'expires_on' => today()->subYear()]);
        $shower = WaterOutlet::create(['name' => 'Warehouse shower', 'supply' => 'hot']);
        $idea = Suggestion::create(['user_id' => null, 'title' => 'Bike shelter by the warehouse', 'body' => 'Bikes get soaked.', 'status' => 'done']);

        $safety = User::factory()->withPermissions('inductions.view', 'water.view', 'suggestions.view')->create();
        $groups = $this->actingAs($safety)->getJson(route('find', ['q' => 'okafor']))->assertOk()->json('groups');
        $this->assertSame(['Site inductions'], array_column($groups, 'label'));
        $this->assertSame(['Sam Okafor', 'Jo Price'], array_column($groups[0]['items'], 'title'));
        $this->assertStringStartsWith('Staff · expired', $groups[0]['items'][0]['detail']);

        $groups = $this->getJson(route('find', ['q' => 'warehouse']))->json('groups');
        $this->assertSame(['Water outlets', 'Suggestions'], array_column($groups, 'label'));
        $this->assertSame(route('water.index').'#outlet-'.$shower->id, $groups[0]['items'][0]['url']);
        $this->assertSame(route('suggestions.index', ['tab' => 'closed']).'#suggestion-'.$idea->id, $groups[1]['items'][0]['url']);

        $this->actingAs(User::factory()->withPermissions('directory.view')->create())
            ->getJson(route('find', ['q' => 'shower']))->assertExactJson(['groups' => []]);
    }

    public function test_search_finds_desks_supplies_requests_and_pest_sightings(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $priya = User::factory()->withPermissions('desks.view', 'supplies.view', 'pests.view')->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $desk = Desk::create(['code' => 'C1-07', 'area' => 'By the printer']);
        $mine = SupplyRequest::create(['user_id' => $priya->id, 'item' => 'Printer toner', 'quantity' => 2]);
        $toms = SupplyRequest::create(['user_id' => $tom->id, 'item' => 'Printer paper', 'quantity' => 5, 'status' => 'fulfilled']);
        $sighting = PestSighting::create(['location' => 'Printer room', 'pest' => 'rodents']);

        $groups = $this->actingAs($priya)->getJson(route('find', ['q' => 'printer']))->assertOk()->json('groups');
        $this->assertSame(['Desks', 'Supplies requests', 'Pest sightings'], array_column($groups, 'label'));
        $this->assertSame(route('desks.index').'#desk-'.$desk->id, $groups[0]['items'][0]['url']);
        $this->assertSame(['2 × Printer toner'], array_column($groups[1]['items'], 'title'));
        $this->assertSame(route('supplies.index', ['tab' => 'mine']).'#supply-'.$mine->id, $groups[1]['items'][0]['url']);
        $this->assertSame(['Rats or mice: Printer room'], array_column($groups[2]['items'], 'title'));
        $this->assertSame(route('pests.index').'#sighting-'.$sighting->id, $groups[2]['items'][0]['url']);

        $stores = User::factory()->withPermissions('supplies.view', 'supplies.edit')->create();
        $groups = $this->actingAs($stores)->getJson(route('find', ['q' => 'printer']))->json('groups');
        $this->assertSame(['Supplies requests'], array_column($groups, 'label'));
        $this->assertSame([route('supplies.index', ['tab' => 'done']).'#supply-'.$toms->id, route('supplies.index', ['tab' => 'waiting']).'#supply-'.$mine->id], array_column($groups[0]['items'], 'url'));
    }

    public function test_search_finds_meetings_toolbox_talks_pat_appliances_and_dock_bookings(): void
    {
        $this->travelTo('2026-12-09 08:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $sam = User::factory()->withPermissions('meetings.view', 'toolbox_talks.view', 'pat.view', 'docks.view')->create(['name' => 'Sam Okafor']);
        $meeting = Meeting::create(['title' => 'Forklift review', 'held_on' => '2026-12-01', 'user_id' => $sam->id]);
        $talk = ToolboxTalk::create(['topic' => 'Forklift pedestrian zones', 'given_on' => '2026-12-02', 'given_by_id' => $sam->id, 'user_id' => $sam->id]);
        $charger = PatAppliance::create(['asset_code' => 'PAT-0007', 'description' => 'Forklift charger', 'location' => 'Warehouse B']);
        $dock = LoadingDock::create(['name' => 'Dock 1']);
        $booking = DockBooking::create(['loading_dock_id' => $dock->id, 'kind' => 'delivery', 'haulier' => 'Forklift Parts Ltd', 'starts_at' => '2026-12-10 09:00', 'ends_at' => '2026-12-10 10:00', 'user_id' => $sam->id]);
        DockBooking::create(['loading_dock_id' => $dock->id, 'kind' => 'delivery', 'haulier' => 'Forklift Parts Ltd', 'starts_at' => '2026-11-20 09:00', 'ends_at' => '2026-11-20 10:00', 'user_id' => $sam->id]);

        $groups = $this->actingAs($sam)->getJson(route('find', ['q' => 'forklift']))->assertOk()->json('groups');
        $this->assertSame(['Meetings', 'Toolbox talks', 'PAT appliances', 'Dock bookings'], array_column($groups, 'label'));
        $this->assertSame(route('meetings.show', $meeting), $groups[0]['items'][0]['url']);
        $this->assertSame('Held 1 Dec 2026', $groups[0]['items'][0]['detail']);
        $this->assertSame(route('toolbox-talks.show', $talk), $groups[1]['items'][0]['url']);
        $this->assertSame(['PAT-0007 · Forklift charger'], array_column($groups[2]['items'], 'title'));
        $this->assertSame(route('pat.show', $charger), $groups[2]['items'][0]['url']);
        $this->assertSame([route('docks.index', ['date' => '2026-12-10']).'#dock-booking-'.$booking->id], array_column($groups[3]['items'], 'url'));
        $this->assertSame('Dock 1 · Thu 10 Dec 09:00–10:00', $groups[3]['items'][0]['detail']);

        $nobody = User::factory()->create();
        $this->actingAs($nobody)->getJson(route('find', ['q' => 'forklift']))->assertExactJson(['groups' => []]);
    }

    public function test_search_finds_asbestos_fridges_lifting_equipment_and_out_of_hours_requests(): void
    {
        $this->travelTo('2026-12-09 14:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $sam = User::factory()->withPermissions('asbestos.view', 'fridges.view', 'lifting.view', 'after_hours.view', 'after_hours.approve')->create(['name' => 'Sam Okafor']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $board = AsbestosItem::create(['reference' => 'ACM-04', 'material' => 'Insulating board', 'location' => 'Plant room', 'reinspect_months' => 12]);
        $fridge = Fridge::create(['name' => 'Plant room vaccine fridge', 'kind' => 'medical', 'min_c' => 2, 'max_c' => 8]);
        $hoist = LiftingEquipment::create(['reference' => 'LE-04', 'name' => 'Plant room hoist', 'kind' => 'hoist', 'location' => 'Building C', 'swl_kg' => 1000, 'exam_months' => 12]);
        $tonight = AfterHoursRequest::create(['user_id' => $tom->id, 'area' => 'Plant room', 'starts_at' => '2026-12-09 20:00', 'ends_at' => '2026-12-09 22:00', 'reason' => 'Chiller alarm', 'status' => 'approved']);
        $waiting = AfterHoursRequest::create(['user_id' => $tom->id, 'starts_at' => '2026-12-12 09:00', 'ends_at' => '2026-12-12 12:00', 'reason' => 'Plant room tidy', 'status' => 'pending']);
        AfterHoursRequest::create(['user_id' => $tom->id, 'starts_at' => '2026-12-01 20:00', 'ends_at' => '2026-12-01 22:00', 'reason' => 'Plant room past', 'status' => 'approved']);

        $groups = $this->actingAs($sam)->getJson(route('find', ['q' => 'plant room']))->assertOk()->json('groups');
        $this->assertSame(['Asbestos', 'Fridges', 'Lifting equipment', 'Out of hours'], array_column($groups, 'label'));
        $this->assertSame(['ACM-04 · Insulating board', route('asbestos.show', $board)], [$groups[0]['items'][0]['title'], $groups[0]['items'][0]['url']]);
        $this->assertSame(route('fridges.show', $fridge), $groups[1]['items'][0]['url']);
        $this->assertSame(['LE-04 · Plant room hoist', '1 t · Building C'], [$groups[2]['items'][0]['title'], $groups[2]['items'][0]['detail']]);
        $this->assertSame([
            route('after-hours.index', ['tab' => 'tonight']).'#request-'.$tonight->id,
            route('after-hours.index', ['tab' => 'pending']).'#request-'.$waiting->id,
        ], array_column($groups[3]['items'], 'url'));
        $this->assertSame('Tom Achebe · Chiller alarm', $groups[3]['items'][0]['title']);

        // Requests are found by who made them too.
        $this->assertCount(2, collect($this->getJson(route('find', ['q' => 'achebe']))->json('groups'))->firstWhere('label', 'Out of hours')['items']);

        // Without the approve permission, other people's requests stay out.
        $viewer = User::factory()->withPermissions('after_hours.view')->create();
        $this->actingAs($viewer)->getJson(route('find', ['q' => 'plant room']))->assertExactJson(['groups' => []]);
    }

    public function test_search_finds_fire_safety_ladders_defibrillators_and_safety_stations(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        EmergencyLight::create(['reference' => 'EL-07', 'kind' => 'exit_sign', 'location' => 'Stair 2 exit']);
        FireDoor::create(['reference' => 'FD-07', 'location' => 'Stair 2, ground floor', 'rating' => 'FD60', 'inspect_months' => 6]);
        $ladder = Ladder::create(['reference' => 'LAD-07', 'kind' => 'stepladder', 'location' => 'Stair 2 cupboard', 'inspect_months' => 6]);
        Defibrillator::create(['reference' => 'AED-07', 'location' => 'Stair 2 lobby', 'retired_on' => today()]);
        SafetyStation::create(['reference' => 'SK-07', 'kind' => 'spill_oil', 'location' => 'Stair 2 loading bay']);

        $everything = User::factory()->withPermissions('fire_safety.view', 'ladders.view', 'defibrillators.view', 'safety_stations.view')->create();
        $groups = $this->actingAs($everything)->getJson(route('find', ['q' => 'stair 2']))->assertOk()->json('groups');
        $this->assertSame(['Emergency lights', 'Fire doors', 'Ladders', 'Defibrillators', 'Eyewash and spill kits'], array_column($groups, 'label'));
        $this->assertSame(['EL-07 · Exit sign', 'FD-07 · FD60', 'LAD-07 · Stepladder', 'AED-07', 'SK-07 · Oil spill kit'], array_map(fn (array $group): string => $group['items'][0]['title'], $groups));
        $this->assertSame(['Retired', route('ladders.show', $ladder)], [$groups[3]['items'][0]['detail'], $groups[2]['items'][0]['url']]);

        $ladders = User::factory()->withPermissions('ladders.view')->create();
        $this->assertSame(['Ladders'], array_column($this->actingAs($ladders)->getJson(route('find', ['q' => 'lad-07']))->json('groups'), 'label'));
        $this->actingAs($ladders)->getJson(route('find', ['q' => 'stair 2']))->assertJsonCount(1, 'groups');
    }

    public function test_search_finds_the_new_safety_registers_but_not_evacuation_plans(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $kiln = Building::factory()->create(['name' => 'Kiln house']);
        $assessment = FireRiskAssessment::create(['building_id' => $kiln->id, 'assessed_on' => '2026-06-01', 'assessor' => 'J. Reid', 'risk_level' => 'moderate', 'review_months' => 12]);
        BuildingCertificate::create(['building_id' => $kiln->id, 'kind' => 'gas_safety', 'issued_on' => '2026-03-01', 'expires_on' => '2027-03-01', 'satisfactory' => true]);
        RackingRun::create(['reference' => 'KILN 1', 'description' => 'Kiln house shelving']);
        Forklift::create(['reference' => 'KILN FLT', 'kind' => 'counterbalance', 'make_model' => 'Linde E20']);
        LevSystem::create(['reference' => 'LEV 9', 'name' => 'Kiln extraction hood', 'controls' => 'Kiln fumes', 'exam_months' => 14]);
        $kilnPerson = User::factory()->create(['name' => 'Kiln Operator']);
        SafetyRole::create(['name' => 'First aider'])->holders()->create(['user_id' => $kilnPerson->id, 'building_id' => $kiln->id]);
        EvacuationPlan::create(['user_id' => $kilnPerson->id, 'building_id' => $kiln->id, 'needs' => ['mobility'], 'route' => 'Kiln house side door', 'reviewed_on' => today()]);

        $everything = User::factory()->withPermissions('fire_safety.view', 'building_certificates.view', 'racking.view', 'forklifts.view', 'lev.view', 'safety_roles.view', 'peeps.view', 'peeps.view_all')->create();
        $groups = $this->actingAs($everything)->getJson(route('find', ['q' => 'kiln']))->assertOk()->json('groups');
        $this->assertSame(['Fire risk assessments', 'Building certificates', 'Racking', 'Forklifts', 'Extraction (LEV)', 'Safety roles'], array_column($groups, 'label'));
        $this->assertSame(
            ['Kiln house · Moderate risk', 'Kiln house · Gas safety', 'Run KILN 1', 'KILN FLT · Counterbalance', 'LEV 9 · Kiln extraction hood', 'Kiln Operator · First aider'],
            array_map(fn (array $group): string => $group['items'][0]['title'], $groups),
        );
        $this->assertSame(route('fire-risk.show', $assessment), $groups[0]['items'][0]['url']);

        $racking = User::factory()->withPermissions('racking.view')->create();
        $this->assertSame(['Racking'], array_column($this->actingAs($racking)->getJson(route('find', ['q' => 'kiln']))->json('groups'), 'label'));
    }

    public function test_search_finds_the_new_people_registers_for_the_people_who_run_them(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $starter = User::factory()->create(['name' => 'Kiln Starter']);
        DrivingLicenceCheck::create(['user_id' => $starter->id, 'checked_on' => '2026-12-01', 'valid' => true, 'categories' => 'B', 'points' => 0]);
        $probation = Probation::create(['user_id' => $starter->id, 'starts_on' => '2026-11-01', 'midpoint_on' => '2027-02-01', 'ends_on' => '2027-05-01']);
        HealthSurveillanceEnrolment::create(['user_id' => $starter->id, 'kind' => 'hearing']);
        TrainingRequest::create(['user_id' => $starter->id, 'title' => 'Forklift novice', 'reason' => 'Goods-in', 'status' => 'pending']);

        $hr = User::factory()->withPermissions('right_to_work.view', 'driving_licences.view', 'probation.view', 'probation.view_all', 'health_surveillance.view', 'training_requests.view', 'training_requests.manage')->create();
        $groups = $this->actingAs($hr)->getJson(route('find', ['q' => 'kiln']))->assertOk()->json('groups');
        $this->assertSame(['Right to work', 'Driver checks', 'Probation', 'Health surveillance', 'Training requests'], array_column($groups, 'label'));
        $this->assertSame(
            ['No check on file', 'Last checked 1 Dec 2026', 'Ends 1 May 2027', 'Hearing (audiometry)', 'Waiting for a decision'],
            array_map(fn (array $group): string => $group['items'][0]['detail'], $groups),
        );
        $this->assertSame(route('probation.show', $probation), $groups[2]['items'][0]['url']);

        $manager = User::factory()->withPermissions('probation.view', 'training_requests.view')->create();
        $this->assertSame([], $this->actingAs($manager)->getJson(route('find', ['q' => 'kiln']))->json('groups'));
    }

    public function test_search_finds_published_articles_and_events(): void
    {
        KbArticle::create(['title' => 'Reset your password', 'category' => 'IT', 'body' => 'Use the sign-in page.', 'is_published' => true]);
        KbArticle::create(['title' => 'Password manager rollout', 'category' => 'IT', 'body' => 'Draft.', 'is_published' => false]);
        $event = CompanyEvent::create(['title' => 'Summer barbecue', 'location' => 'Yard by the password gate', 'starts_at' => '2027-06-20 16:00']);

        Tag::everyone()->update(['permissions' => ['knowledge_base.view', 'events.view']]);
        $groups = $this->actingAs(User::factory()->create())->getJson(route('find', ['q' => 'password']))->assertOk()->json('groups');
        $this->assertSame(['Knowledge base', 'Events'], array_column($groups, 'label'));
        $this->assertSame(['Reset your password', 'IT'], [$groups[0]['items'][0]['title'], $groups[0]['items'][0]['detail']]);
        $this->assertCount(1, $groups[0]['items']);
        $this->assertSame(['Sun 20 Jun 2027, 16:00 · Yard by the password gate', route('events.show', $event)], [$groups[1]['items'][0]['detail'], $groups[1]['items'][0]['url']]);
    }

    public function test_search_finds_the_new_security_registers_only_where_the_searcher_may_look(): void
    {
        $guard = User::factory()->withPermissions('contractors.view', 'penalty_charges.view', 'alarms.view', 'cctv.view')->create();
        $other = User::factory()->create();
        $yard = Building::factory()->create(['name' => 'Yard']);
        ContractorVisit::create(['company' => 'Kestrel Roofing', 'contact_name' => 'Jo Price', 'work' => 'Gutters', 'signed_in_at' => '2026-12-09 08:00', 'rams_checked' => true, 'inducted' => true]);
        PenaltyCharge::create(['registration' => 'KE21STR', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN1', 'issued_on' => '2026-12-01', 'offence' => 'Parking', 'location' => 'Kestrel Street', 'amount_cents' => 7000, 'status' => 'open', 'driver_id' => $guard->id]);
        PenaltyCharge::create(['registration' => 'KE22STR', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN2', 'issued_on' => '2026-12-02', 'offence' => 'Parking', 'location' => 'Kestrel Street', 'amount_cents' => 7000, 'status' => 'open', 'driver_id' => $other->id]);
        AlarmActivation::create(['building_id' => $yard->id, 'activated_at' => '2026-12-08 02:10', 'zone' => 'Kestrel gate', 'cause' => 'false_alarm']);
        $mine = CctvRequest::create(['requested_by_id' => $guard->id, 'reason' => 'incident', 'cameras' => 'Kestrel gate', 'footage_from' => '2026-12-08 02:00', 'footage_to' => '2026-12-08 03:00', 'status' => 'pending']);
        CctvRequest::create(['requested_by_id' => $other->id, 'reason' => 'incident', 'cameras' => 'Kestrel yard', 'footage_from' => '2026-12-08 02:00', 'footage_to' => '2026-12-08 03:00', 'status' => 'pending']);

        $groups = $this->actingAs($guard)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $this->assertSame(['Contractors', 'Penalty charges', 'Alarm activations', 'CCTV requests'], array_column($groups, 'label'));
        $this->assertSame('Kestrel Roofing · Jo Price', $groups[0]['items'][0]['title']);
        $this->assertSame(['KE21STR'], array_map(fn (array $item): string => explode(' · ', $item['title'])[1], $groups[1]['items']));
        $this->assertSame(['Yard · Kestrel gate', 'Tue 8 Dec 2026, 02:10 · False alarm'], [$groups[2]['items'][0]['title'], $groups[2]['items'][0]['detail']]);
        $this->assertSame([route('cctv.show', $mine)], array_column($groups[3]['items'], 'url'));

        $groups = $this->actingAs($other)->getJson(route('find', ['q' => 'kestrel']))->json('groups');
        $this->assertSame(['Penalty charges'], array_column($groups, 'label'));
        $this->assertSame(['PCN2 · KE22STR'], array_column($groups[0]['items'], 'title'));
    }

    public function test_search_finds_the_new_logistics_registers(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $stores = User::factory()->withPermissions('discrepancies.view', 'supplier_returns.view', 'customer_returns.view', 'couriers.view', 'couriers.edit', 'yard.view', 'stock.view')->create();
        $other = User::factory()->create();
        $kestrel = Supplier::factory()->create(['name' => 'Kestrel Fixings']);
        $item = StockItem::factory()->create(['name' => 'Kestrel sealant']);
        $warehouse = Warehouse::factory()->create(['name' => 'Main store']);
        DeliveryDiscrepancy::create(['supplier_id' => $kestrel->id, 'received_on' => '2026-12-09', 'kind' => 'short', 'item' => 'Kestrel bolts', 'status' => 'open']);
        $return = SupplierReturn::create(['supplier_id' => $kestrel->id, 'reason' => 'faulty', 'status' => 'requested']);
        $return->lines()->create(['description' => 'Kestrel drill', 'quantity' => 1]);
        $customerReturn = CustomerReturn::create(['customer' => 'Kestrel Builders', 'reason' => 'wrong', 'item' => 'Bolts', 'quantity' => 2, 'status' => 'expected']);
        $courier = ['address' => '1 High St', 'postcode' => 'BA1 1AA', 'contents' => 'Papers', 'parcels' => 1, 'service' => 'standard', 'status' => 'requested'];
        $legal = CourierBooking::create([...$courier, 'recipient' => 'Kestrel Legal', 'requested_by_id' => $stores->id]);
        $law = CourierBooking::create([...$courier, 'recipient' => 'Kestrel Law', 'requested_by_id' => $other->id]);
        YardTrailer::create(['trailer_number' => 'KT 100', 'haulier' => 'Kestrel Haulage', 'building_id' => Building::factory()->create(['name' => 'Warehouse B'])->id, 'purpose' => 'inbound', 'load' => 'loaded', 'arrived_at' => '2026-12-10 08:00']);
        StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'KESTREL-7', 'expires_on' => '2027-01-31', 'quantity' => 4, 'received_on' => '2026-12-01']);

        $groups = $this->actingAs($stores)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $byLabel = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['items'], 'title')])->all();
        $this->assertSame(['Kestrel bolts'], $byLabel['Delivery discrepancies']);
        $this->assertSame(["{$return->number()} · Kestrel Fixings"], $byLabel['Supplier returns']);
        $this->assertSame(["{$customerReturn->number()} · Kestrel Builders"], $byLabel['Customer returns']);
        $this->assertSame(["{$law->number()} · Kestrel Law", "{$legal->number()} · Kestrel Legal"], $byLabel['Couriers']);
        $this->assertSame(['KT 100 · Kestrel Haulage'], $byLabel['Yard trailers']);
        $this->assertSame(['Lot KESTREL-7 · Kestrel sealant'], $byLabel['Stock batches']);
        $this->assertSame([route('customer-returns.show', $customerReturn)], array_column(collect($groups)->firstWhere('label', 'Customer returns')['items'], 'url'));
        $this->assertSame(["{$return->number()} · Kestrel Fixings"], array_column($this->getJson(route('find', ['q' => 'rtn-'.$return->id]))->json('groups.0.items'), 'title'));

        $groups = $this->actingAs($other)->getJson(route('find', ['q' => 'kestrel']))->json('groups');
        // Everyone can see stock, and their own courier bookings.
        $this->assertSame(['Couriers', 'Stock batches'], array_column($groups, 'label'));
        $this->assertSame(["{$law->number()} · Kestrel Law"], array_column($groups[0]['items'], 'title'));
    }

    public function test_search_finds_the_new_finance_registers_only_where_the_searcher_may_look(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $finance = User::factory()->withPermissions('purchase_requests.view', 'purchase_requests.manage', 'card_transactions.view', 'card_transactions.manage', 'subscriptions.view', 'insurance.view', 'gifts.view', 'gifts.manage', 'interests.view', 'interests.manage')->create();
        $other = User::factory()->create(['name' => 'Sam Okafor']);
        $ladder = PurchaseRequest::create(['requested_by_id' => $other->id, 'item' => 'Kestrel ladder', 'quantity' => 1, 'reason' => 'Loft', 'status' => 'pending']);
        $gloves = PurchaseRequest::create(['requested_by_id' => $finance->id, 'item' => 'Gloves', 'quantity' => 5, 'reason' => 'For the Kestrel job', 'status' => 'ordered']);
        $card = CompanyCard::create(['holder_id' => $other->id, 'name' => 'Visa', 'last_four' => '4421']);
        $line = CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => '2026-12-08', 'merchant' => 'Kestrel Tools', 'amount_cents' => 4500, 'category' => 'equipment', 'status' => 'unexplained']);
        SoftwareSubscription::create(['name' => 'Kestrel CAD', 'vendor' => 'Kestrel Software', 'category' => 'design', 'billing' => 'annual', 'cost_cents' => 120000, 'renews_on' => '2027-03-01', 'notice_days' => 30, 'status' => 'active']);
        $policy = InsurancePolicy::create(['kind' => 'motor', 'insurer' => 'Roadwise', 'policy_number' => 'RW-1', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31', 'premium_cents' => 90000]);
        $policy->claims()->create(['incident_on' => '2026-11-01', 'description' => 'Van hit a bollard at Kestrel Road', 'status' => 'open']);
        $gift = Gift::create(['user_id' => $other->id, 'direction' => 'received', 'kind' => 'gift', 'counterparty' => 'Kestrel Fixings', 'description' => 'Hamper', 'value_cents' => 4000, 'occurred_on' => '2026-12-01', 'status' => 'noted']);
        InterestDeclaration::create(['user_id' => $other->id, 'kind' => 'family', 'party' => 'Kestrel Holdings', 'details' => 'My sister is a director.']);

        $groups = $this->actingAs($finance)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $byLabel = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['items'], 'title')])->all();
        $this->assertSame(["{$gloves->number()} · Gloves", "{$ladder->number()} · Kestrel ladder"], $byLabel['Purchase requests']);
        $this->assertSame(['Kestrel Tools · £45.00'], $byLabel['Card payments']);
        $this->assertSame(['Kestrel CAD · Kestrel Software'], $byLabel['Subscriptions']);
        $this->assertSame('Renews 1 Mar 2027', collect($groups)->firstWhere('label', 'Subscriptions')['items'][0]['detail']);
        $this->assertSame([$policy->label()], $byLabel['Insurance']);
        $this->assertSame(['Gift from Kestrel Fixings'], $byLabel['Gifts and hospitality']);
        $this->assertSame(['Kestrel Holdings · Family or close friend there'], $byLabel['Declarations of interest']);
        $this->assertSame(["{$ladder->number()} · Kestrel ladder"], array_column($this->getJson(route('find', ['q' => 'req-'.$ladder->id]))->json('groups.0.items'), 'title'));

        $groups = $this->actingAs($other)->getJson(route('find', ['q' => 'kestrel']))->json('groups');
        $byLabel = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['items'], 'url')])->all();
        $this->assertSame(['Purchase requests', 'Card payments', 'Gifts and hospitality', 'Declarations of interest'], array_keys($byLabel));
        $this->assertSame([route('purchase-requests.show', $ladder)], $byLabel['Purchase requests']);
        $this->assertSame([route('company-cards.lines.show', $line)], $byLabel['Card payments']);
        $this->assertSame([route('gifts.show', $gift)], $byLabel['Gifts and hospitality']);
        $this->assertSame([route('interests.index', ['tab' => 'mine'])], $byLabel['Declarations of interest']);
    }

    public function test_search_finds_the_governance_registers_without_giving_away_who_raised_a_concern(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $compliance = User::factory()->withPermissions('data_requests.view', 'breaches.view', 'breaches.manage', 'retention.view', 'whistleblowing.view', 'whistleblowing.manage', 'complaints.view', 'audits.view', 'legal.view', 'continuity.view')->create();
        $staff = User::factory()->withPermissions('breaches.view', 'whistleblowing.view')->create(['name' => 'Robin Hale']);
        $other = User::factory()->create();
        $dataRequest = DataRequest::create(['kind' => 'access', 'requester_name' => 'Kestrel Ward', 'received_on' => '2026-12-01', 'details' => 'Copy of my file', 'status' => 'open']);
        $mine = DataBreach::create(['title' => 'Kestrel list emailed to the wrong person', 'discovered_at' => '2026-12-09 09:00:00', 'description' => 'X', 'status' => 'open', 'reported_by_id' => $staff->id]);
        $lost = DataBreach::create(['title' => 'Kestrel laptop lost', 'discovered_at' => '2026-12-08 09:00:00', 'description' => 'X', 'status' => 'open', 'reported_by_id' => $other->id]);
        RetentionRule::create(['record' => 'Kestrel contracts', 'category' => 'finance', 'keep_months' => 72, 'from_event' => 'the end of the contract', 'disposal' => 'shred']);
        $named = WhistleblowingReport::create(['reference' => 'WB-KEST01', 'category' => 'safety', 'summary' => 'Kestrel ladder misuse', 'details' => 'X', 'reporter_id' => $staff->id, 'anonymous' => false, 'status' => 'received']);
        WhistleblowingReport::create(['reference' => 'WB-KEST02', 'category' => 'fraud', 'summary' => 'Kestrel invoices', 'details' => 'X', 'anonymous' => true, 'status' => 'received']);
        $complaint = Complaint::create(['complainant' => 'Kestrel Foods', 'received_on' => '2026-12-02', 'channel' => 'email', 'category' => 'delivery', 'summary' => 'Late pallets', 'details' => 'X', 'status' => 'open']);
        Audit::create(['title' => 'Kestrel site audit', 'planned_on' => '2027-01-15', 'status' => 'planned']);
        LegalRequirement::create(['title' => 'Kestrel Act', 'area' => 'other', 'applies_how' => 'X', 'evaluate_every_months' => 12]);
        ContinuityPlan::create(['title' => 'Kestrel outage', 'scenario' => 'X', 'recovery_hours' => 4, 'first_steps' => 'X', 'test_every_months' => 12]);

        $groups = $this->actingAs($compliance)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $byLabel = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['items'], 'title')])->all();
        $this->assertSame(["{$dataRequest->reference()} · Kestrel Ward"], $byLabel['Data requests']);
        $this->assertSame(["{$mine->reference()} · Kestrel list emailed to the wrong person", "{$lost->reference()} · Kestrel laptop lost"], $byLabel['Data breaches']);
        $this->assertSame(['Kestrel contracts'], $byLabel['Records retention']);
        $this->assertSame(['WB-KEST02 · Kestrel invoices', 'WB-KEST01 · Kestrel ladder misuse'], $byLabel['Whistleblowing']);
        $this->assertSame(["{$complaint->reference()} · Late pallets"], $byLabel['Complaints']);
        $this->assertSame(['Kestrel site audit'], $byLabel['Internal audits']);
        $this->assertSame(['Kestrel Act'], $byLabel['Legal register']);
        $this->assertSame(['Kestrel outage'], $byLabel['Continuity plans']);
        $this->assertStringNotContainsString('Robin Hale', json_encode($groups));
        $this->assertSame(["{$lost->reference()} · Kestrel laptop lost"], array_column($this->getJson(route('find', ['q' => 'br-'.$lost->id]))->json('groups.0.items'), 'title'));

        // Everyone else finds only the breaches and concerns they raised in their own name,
        // and no data requests or complaints.
        $groups = $this->actingAs($staff)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $urls = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['items'], 'url')])->all();
        $this->assertArrayNotHasKey('Data requests', $urls);
        $this->assertArrayNotHasKey('Complaints', $urls);
        $this->assertSame([route('data-breaches.show', $mine)], $urls['Data breaches']);
        $this->assertSame([route('whistleblowing.show', $named)], $urls['Whistleblowing']);
    }

    public function test_search_finds_the_it_and_plant_registers_and_access_reviews_only_for_their_reviewer(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $it = User::factory()->withPermissions('changes.view', 'access_reviews.view', 'renewals.view', 'backups.view', 'outages.view', 'fgas.view', 'pressure.view')->create();
        $reviewer = User::factory()->create(['name' => 'Robin Hale']);
        $other = User::factory()->create();
        $firewall = ChangeRequest::create(['title' => 'Upgrade the Kestrel firewall', 'system' => 'Firewall', 'kind' => 'normal', 'description' => 'X', 'reason' => 'X', 'risk' => 'medium', 'impact' => 'X', 'starts_at' => '2026-12-12 18:00:00', 'ends_at' => '2026-12-12 20:00:00', 'status' => 'pending']);
        $review = AccessReview::create(['system' => 'Kestrel finance', 'reviewer_id' => $reviewer->id, 'due_on' => '2026-12-20', 'status' => 'open']);
        ItRenewal::create(['kind' => 'domain', 'name' => 'kestrel.example', 'provider' => 'Registrar', 'expires_on' => '2026-12-01', 'auto_renews' => false, 'status' => 'active']);
        BackupJob::create(['name' => 'Kestrel database', 'covers' => 'X', 'destination' => 'Cloud', 'frequency' => 'daily', 'restore_test_every_months' => 3, 'status' => 'active']);
        ServiceOutage::create(['service' => 'Kestrel portal', 'impact' => 'down', 'summary' => 'Login fails', 'started_at' => '2026-12-10 09:00:00', 'status' => 'open']);
        FgasUnit::create(['reference' => 'AC 1', 'name' => 'Kestrel room air conditioning', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 4.2]);
        PressureSystem::create(['reference' => 'PS 1', 'name' => 'Kestrel compressor', 'kind' => 'compressor', 'exam_months' => 26]);

        $groups = $this->actingAs($it)->getJson(route('find', ['q' => 'kestrel']))->assertOk()->json('groups');
        $found = collect($groups)->mapWithKeys(fn (array $group): array => [$group['label'] => array_map(fn (array $item): string => $item['title'].' — '.$item['detail'], $group['items'])])->all();
        $this->assertSame(["{$firewall->reference()} · Upgrade the Kestrel firewall — Firewall · Waiting for approval"], $found['Change requests']);
        $this->assertSame(['Kestrel finance access review — Due 20 Dec 2026'], $found['Access reviews']);
        $this->assertSame(['kestrel.example — Domain name · Expired 1 Dec 2026'], $found['Domains and certificates']);
        $this->assertSame(['Kestrel database — Daily · Cloud'], $found['Backups']);
        $this->assertSame(['Kestrel portal · Login fails — Down since 10 Dec 09:00'], $found['Service outages']);
        $this->assertSame(['AC 1 · Kestrel room air conditioning — R410A · 8.77 t CO2e'], $found['F-gas']);
        $this->assertSame(['PS 1 · Kestrel compressor — Air compressor and receiver'], $found['Pressure systems']);
        $this->assertSame(["{$firewall->reference()} · Upgrade the Kestrel firewall"], array_column($this->getJson(route('find', ['q' => 'chg-'.$firewall->id]))->json('groups.0.items'), 'title'));

        // Reviewers find their own reviews; others don't, nor the IT-only registers.
        $groups = collect($this->actingAs($reviewer)->getJson(route('find', ['q' => 'kestrel']))->json('groups'))->keyBy('label');
        $this->assertSame([route('access-reviews.show', $review)], array_column($groups['Access reviews']['items'], 'url'));
        $groups = collect($this->actingAs($other)->getJson(route('find', ['q' => 'kestrel']))->json('groups'))->keyBy('label');
        foreach (['Access reviews', 'Domains and certificates', 'Backups', 'F-gas'] as $label) {
            $this->assertArrayNotHasKey($label, $groups->all());
        }
    }
}
