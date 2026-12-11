<?php

namespace App\Services;

use App\Http\Controllers\RightToWorkController;
use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\AsbestosItem;
use App\Models\Audit;
use App\Models\BackupJob;
use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\CctvRequest;
use App\Models\ChangeRequest;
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
use App\Models\EmergencyLight;
use App\Models\FgasUnit;
use App\Models\FireDoor;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\Fridge;
use App\Models\Gift;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\InsurancePolicy;
use App\Models\InterestDeclaration;
use App\Models\ItRenewal;
use App\Models\KbArticle;
use App\Models\Ladder;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\Locker;
use App\Models\Meeting;
use App\Models\Parcel;
use App\Models\ParkingPermit;
use App\Models\PatAppliance;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PolicyDocument;
use App\Models\PressureSystem;
use App\Models\Probation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\RackingRun;
use App\Models\RetentionRule;
use App\Models\SafetyRoleHolder;
use App\Models\SafetyStation;
use App\Models\ServiceOutage;
use App\Models\SiteInduction;
use App\Models\SiteKey;
use App\Models\SoftwareSubscription;
use App\Models\StockBatch;
use App\Models\Substance;
use App\Models\Suggestion;
use App\Models\SupplierReturn;
use App\Models\SupplyRequest;
use App\Models\ToolboxTalk;
use App\Models\TrainingCourse;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WaterOutlet;
use App\Models\WhistleblowingReport;
use App\Models\WorkPermit;
use App\Models\YardTrailer;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;

/**
 * The search box across registers: people, keys, parking, permits to work,
 * the fleet, policies, hazardous substances, post, lockers, site inductions, water
 * outlets and suggestions. Each part is only searched when the person may see
 * that register.
 */
class GlobalSearch
{
    public const PER_GROUP = 6;

    public const MIN_LENGTH = 2;

    /**
     * Results grouped by register; empty groups are left out.
     *
     * @return list<array{label: string, more: string|null, items: list<array{title: string, detail: string, url: string}>}>
     */
    public static function for(User $me, string $term, int $perGroup = self::PER_GROUP): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }
        $like = Like::contains(mb_strtolower($term));
        $registration = ParkingPermit::normaliseRegistration($term);
        $lower = fn (Builder $query, string $column) => $query->orWhereRaw('lower('.$query->getQuery()->getGrammar()->wrap($column).') like ? escape \'!\'', [$like]);

        $groups = [];

        if ($me->hasPermission('directory.view')) {
            $groups[] = ['People', route('directory.index', ['q' => $term]), User::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'name'), 'job_title'), 'email'))
                ->orderBy('name')->limit($perGroup)->get()
                ->map(fn (User $person): array => ['title' => $person->name, 'detail' => $person->job_title ?? '', 'url' => route('directory.show', $person)])];
        }

        if ($me->hasPermission('keys.view')) {
            $groups[] = ['Keys', route('keys.index', ['q' => $term]), SiteKey::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'code'), 'opens'))
                ->orderBy('code')->limit($perGroup)->get()
                ->map(fn (SiteKey $key): array => ['title' => $key->code, 'detail' => $key->opens, 'url' => route('keys.show', $key)])];
        }

        if ($me->hasPermission('parking.view')) {
            $groups[] = ['Parking permits', route('parking.index', ['q' => $term, 'tab' => 'all']), ParkingPermit::query()
                ->where(function (Builder $query) use ($lower, $registration): void {
                    $lower($lower($query, 'holder_name'), 'vehicle');
                    if ($registration !== '') {
                        $query->orWhereRaw('registration like ? escape \'!\'', [Like::contains($registration)]);
                    }
                })
                ->with('holder')->latest('valid_until')->limit($perGroup)->get()
                ->map(fn (ParkingPermit $permit): array => [
                    'title' => $permit->registration,
                    'detail' => collect([$permit->holderLabel(), $permit->vehicle, $permit->revoked_at ? 'revoked' : ($permit->valid_until->lt(today()) ? 'expired' : 'until '.$permit->valid_until->format('j M Y'))])->filter()->implode(' · '),
                    'url' => route('parking.index', ['q' => $permit->registration, 'tab' => 'all']),
                ])];
        }

        if ($me->hasPermission('work_permits.view')) {
            $number = preg_match('/^(?:ptw-?)?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Permits to work', route('permits.index'), WorkPermit::query()
                ->where(function (Builder $query) use ($lower, $number): void {
                    $lower($lower($query, 'title'), 'location');
                    if ($number !== null) {
                        $query->orWhere('id', $number);
                    }
                })
                ->latest('starts_at')->limit($perGroup)->get()
                ->map(fn (WorkPermit $permit): array => ['title' => "{$permit->reference()} {$permit->title}", 'detail' => $permit->typeLabel().' · '.$permit->starts_at->format('j M Y'), 'url' => route('permits.show', $permit)])];
        }

        if ($me->hasPermission('fleet.view')) {
            $groups[] = ['Fleet', route('fleet.index', ['q' => $term]), Vehicle::query()
                ->where(function (Builder $query) use ($lower, $registration): void {
                    $lower($query, 'make_model');
                    if ($registration !== '') {
                        $query->orWhereRaw('registration like ? escape \'!\'', [Like::contains($registration)]);
                    }
                })
                ->orderBy('registration')->limit($perGroup)->get()
                ->map(fn (Vehicle $vehicle): array => ['title' => $vehicle->registration, 'detail' => $vehicle->make_model, 'url' => route('fleet.show', $vehicle)])];
        }

        if ($me->hasPermission('policies.view')) {
            $groups[] = ['Policies', route('policies.index'), PolicyDocument::query()
                ->when(! $me->hasPermission('policies.edit'), fn (Builder $query) => $query->for($me))
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'title'), 'summary'), 'body'))
                ->orderBy('title')->limit($perGroup)->get()
                ->map(fn (PolicyDocument $policy): array => ['title' => $policy->title, 'detail' => $policy->summary ?? 'Version '.$policy->version, 'url' => route('policies.show', $policy)])];
        }

        if ($me->hasPermission('substances.view')) {
            $groups[] = ['Hazardous substances', route('substances.index', ['q' => $term]), Substance::query()
                ->whereNull('archived_at')
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'name'), 'supplier'), 'stored_at'))
                ->orderBy('name')->limit($perGroup)->get()
                ->map(fn (Substance $substance): array => ['title' => $substance->name, 'detail' => collect([$substance->supplier, $substance->stored_at])->filter()->implode(' · '), 'url' => route('substances.show', $substance)])];
        }

        if ($me->hasPermission('mailroom.view')) {
            $groups[] = ['Post', route('mailroom.index', ['q' => $term]), Parcel::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'tracking'), 'sender')
                    ->orWhereHas('recipient', fn (Builder $person) => $person->whereRaw('lower(name) like ? escape \'!\'', [$like])))
                ->with('recipient')->latest('received_at')->limit($perGroup)->get()
                ->map(fn (Parcel $parcel): array => [
                    'title' => "{$parcel->recipient?->name}: {$parcel->label()}",
                    'detail' => $parcel->collected_at ? 'collected '.$parcel->collected_at->format('j M Y') : 'waiting since '.$parcel->received_at->format('j M'),
                    'url' => route('mailroom.index', ['q' => $parcel->tracking ?: $parcel->recipient?->name, 'tab' => $parcel->collected_at ? 'collected' : 'waiting']),
                ])];
        }

        if ($me->hasPermission('lockers.view')) {
            $label = (preg_match('/^([a-z0-9]+)-(\d+)$/i', $term, $match) || preg_match('/^([a-z]+)(\d+)$/i', $term, $match)) ? [mb_strtoupper($match[1]), (int) $match[2]] : null;
            $groups[] = ['Lockers', route('lockers.index', ['q' => $term]), Locker::query()
                ->where(function (Builder $query) use ($like, $label): void {
                    $query->whereHas('holder', fn (Builder $person) => $person->whereRaw('lower(name) like ? escape \'!\'', [$like]));
                    if ($label !== null) {
                        $query->orWhere(fn (Builder $exact) => $exact->where('number', $label[1])->whereHas('bank', fn (Builder $bank) => $bank->where('prefix', $label[0])));
                    }
                })
                ->with(['bank', 'holder'])->orderBy('locker_bank_id')->orderBy('number')->limit($perGroup)->get()
                ->map(fn (Locker $locker): array => [
                    'title' => "Locker {$locker->label()}",
                    'detail' => collect([$locker->bank->name, $locker->holder?->name ?? ($locker->out_of_order ? 'out of order' : 'free')])->implode(' · '),
                    'url' => route('lockers.show', $locker->bank),
                ])];
        }

        if ($me->hasPermission('inductions.view')) {
            $groups[] = ['Site inductions', route('inductions.index', ['q' => $term]), SiteInduction::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'contractor_name'), 'company')
                    ->orWhereHas('user', fn (Builder $person) => $person->whereRaw('lower(name) like ? escape \'!\'', [$like])))
                ->with('user')->orderBy('expires_on')->limit($perGroup)->get()
                ->map(fn (SiteInduction $induction): array => [
                    'title' => $induction->name(),
                    'detail' => ($induction->isContractor() ? $induction->company : 'Staff').' · '.($induction->isExpired() ? 'expired ' : 'valid until ').$induction->expires_on->format('j M Y'),
                    'url' => route('inductions.index', ['q' => $induction->isContractor() ? $induction->contractor_name : $induction->user?->name]),
                ])];
        }

        if ($me->hasPermission('water.view')) {
            $groups[] = ['Water outlets', route('water.index'), WaterOutlet::query()
                ->where(fn (Builder $query) => $lower($query, 'name'))
                ->with('building')->orderBy('name')->limit($perGroup)->get()
                ->map(fn (WaterOutlet $outlet): array => [
                    'title' => $outlet->name,
                    'detail' => collect([$outlet->supplyLabel(), $outlet->building?->name])->filter()->implode(' · '),
                    'url' => route('water.index').'#outlet-'.$outlet->id,
                ])];
        }

        if ($me->hasPermission('suggestions.view')) {
            // Only the idea itself is searched, so an anonymous author can't be found by name.
            $groups[] = ['Suggestions', route('suggestions.index'), Suggestion::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'title'), 'body'))
                ->latest()->limit($perGroup)->get()
                ->map(fn (Suggestion $suggestion): array => [
                    'title' => $suggestion->title,
                    'detail' => $suggestion->statusLabel(),
                    'url' => route('suggestions.index', array_filter(['tab' => in_array($suggestion->status, Suggestion::TABS['open'], true) ? null : 'closed'])).'#suggestion-'.$suggestion->id,
                ])];
        }

        if ($me->hasPermission('desks.view')) {
            $groups[] = ['Desks', route('desks.index'), Desk::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'code'), 'area'), 'features'))
                ->with('building')->orderBy('code')->limit($perGroup)->get()
                ->map(fn (Desk $desk): array => [
                    'title' => "Desk {$desk->code}",
                    'detail' => $desk->out_of_use ? 'Out of use' : collect([$desk->building?->name, $desk->area])->filter()->implode(' · '),
                    'url' => route('desks.index').'#desk-'.$desk->id,
                ])];
        }

        if ($me->hasPermission('supplies.view')) {
            // Stores search every request; everyone else only their own.
            $handlesSupplies = $me->hasPermission('supplies.edit');
            $groups[] = ['Supplies requests', route('supplies.index'), SupplyRequest::query()
                ->where(fn (Builder $query) => $lower($query, 'item'))
                ->when(! $handlesSupplies, fn (Builder $query) => $query->whereBelongsTo($me))
                ->with('user')->latest()->latest('id')->limit($perGroup)->get()
                ->map(fn (SupplyRequest $supply): array => [
                    'title' => "{$supply->quantity} × {$supply->item}",
                    'detail' => $supply->statusLabel().' · '.$supply->user->name,
                    'url' => route('supplies.index', ['tab' => ! $handlesSupplies ? 'mine' : match ($supply->status) {
                        'waiting' => 'waiting', 'cancelled' => 'mine', default => 'done',
                    }]).'#supply-'.$supply->id,
                ])];
        }

        if ($me->hasPermission('pests.view')) {
            $groups[] = ['Pest sightings', route('pests.index'), PestSighting::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'location'), 'note'))
                ->with('building')->orderByRaw('resolved_at is not null')->latest()->limit($perGroup)->get()
                ->map(fn (PestSighting $sighting): array => [
                    'title' => "{$sighting->pestLabel()}: {$sighting->place()}",
                    'detail' => $sighting->resolved_at ? 'Closed '.$sighting->resolved_at->format('j M Y') : 'Open since '.$sighting->created_at->format('j M'),
                    'url' => route('pests.index').($sighting->resolved_at ? '' : '#sighting-'.$sighting->id),
                ])];
        }

        if ($me->hasPermission('meetings.view')) {
            $groups[] = ['Meetings', route('meetings.index'), Meeting::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'title'), 'notes'))
                ->latest('held_on')->latest('id')->limit($perGroup)->get()
                ->map(fn (Meeting $meeting): array => [
                    'title' => $meeting->title,
                    'detail' => 'Held '.$meeting->held_on->format('j M Y'),
                    'url' => route('meetings.show', $meeting),
                ])];
        }

        if ($me->hasPermission('toolbox_talks.view')) {
            $groups[] = ['Toolbox talks', route('toolbox-talks.index'), ToolboxTalk::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'topic'), 'location'))
                ->with('givenBy')->latest('given_on')->latest('id')->limit($perGroup)->get()
                ->map(fn (ToolboxTalk $talk): array => [
                    'title' => $talk->topic,
                    'detail' => collect([$talk->given_on->format('j M Y'), $talk->givenBy?->name])->filter()->implode(' · '),
                    'url' => route('toolbox-talks.show', $talk),
                ])];
        }

        if ($me->hasPermission('pat.view')) {
            $groups[] = ['PAT appliances', route('pat.index'), PatAppliance::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'asset_code'), 'description'), 'location'))
                ->with(['building', 'lastTest'])->orderByRaw('retired_at is not null')->orderBy('asset_code')->limit($perGroup)->get()
                ->map(fn (PatAppliance $appliance): array => [
                    'title' => "{$appliance->asset_code} · {$appliance->description}",
                    'detail' => $appliance->retired_at ? 'Retired' : $appliance->place(),
                    'url' => route('pat.show', $appliance),
                ])];
        }

        if ($me->hasPermission('docks.view')) {
            // Slots from a week ago onwards: older ones are history nobody looks up.
            $groups[] = ['Dock bookings', route('docks.index'), DockBooking::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'haulier'), 'reference'))
                ->where('starts_at', '>=', today()->subDays(7))
                ->with('dock')->orderBy('starts_at')->limit($perGroup)->get()
                ->map(fn (DockBooking $booking): array => [
                    'title' => collect([$booking->haulier, $booking->reference])->filter()->implode(' · '),
                    'detail' => "{$booking->dock->name} · {$booking->starts_at->format('D j M')} {$booking->timeRange()}",
                    'url' => route('docks.index', ['date' => $booking->starts_at->toDateString()]).'#dock-booking-'.$booking->id,
                ])];
        }

        if ($me->hasPermission('asbestos.view')) {
            $groups[] = ['Asbestos', route('asbestos.index'), AsbestosItem::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'reference'), 'material'), 'location'))
                ->with(['building', 'lastInspection'])->orderByRaw('removed_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (AsbestosItem $item): array => [
                    'title' => "{$item->reference} · {$item->material}",
                    'detail' => $item->removed_on ? 'Removed' : $item->place(),
                    'url' => route('asbestos.show', $item),
                ])];
        }

        if ($me->hasPermission('fridges.view')) {
            $groups[] = ['Fridges', route('fridges.index'), Fridge::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'name'), 'location'))
                ->with('building')->orderByRaw('retired_at is not null')->orderBy('name')->limit($perGroup)->get()
                ->map(fn (Fridge $fridge): array => [
                    'title' => $fridge->name,
                    'detail' => $fridge->retired_at ? 'Retired' : $fridge->place(),
                    'url' => route('fridges.show', $fridge),
                ])];
        }

        if ($me->hasPermission('lifting.view')) {
            $groups[] = ['Lifting equipment', route('lifting.index'), LiftingEquipment::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'reference'), 'name'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (LiftingEquipment $item): array => [
                    'title' => "{$item->reference} · {$item->name}",
                    'detail' => $item->retired_on ? 'Retired' : collect([$item->loadLabel(), $item->place()])->filter()->implode(' · '),
                    'url' => route('lifting.show', $item),
                ])];
        }

        if ($me->hasPermission('fire_safety.view')) {
            $groups[] = ['Emergency lights', route('emergency-lighting.index', ['tab' => 'all', 'q' => $term]), EmergencyLight::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (EmergencyLight $light): array => [
                    'title' => "{$light->reference} · ".(EmergencyLight::KINDS[$light->kind] ?? $light->kind),
                    'detail' => $light->retired_on ? 'Retired' : $light->place(),
                    'url' => route('emergency-lighting.show', $light),
                ])];
            $groups[] = ['Fire doors', route('fire-doors.index', ['tab' => 'all', 'q' => $term]), FireDoor::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (FireDoor $door): array => [
                    'title' => "{$door->reference} · {$door->rating}",
                    'detail' => $door->retired_on ? 'Retired' : $door->place(),
                    'url' => route('fire-doors.show', $door),
                ])];
        }

        if ($me->hasPermission('ladders.view')) {
            $groups[] = ['Ladders', route('ladders.index', ['tab' => 'all', 'q' => $term]), Ladder::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (Ladder $ladder): array => [
                    'title' => "{$ladder->reference} · ".(Ladder::KINDS[$ladder->kind] ?? $ladder->kind),
                    'detail' => $ladder->retired_on ? 'Retired' : $ladder->place(),
                    'url' => route('ladders.show', $ladder),
                ])];
        }

        if ($me->hasPermission('defibrillators.view')) {
            $groups[] = ['Defibrillators', route('defibrillators.index', ['tab' => 'all', 'q' => $term]), Defibrillator::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (Defibrillator $defibrillator): array => [
                    'title' => $defibrillator->reference,
                    'detail' => $defibrillator->retired_on ? 'Retired' : $defibrillator->place(),
                    'url' => route('defibrillators.show', $defibrillator),
                ])];
        }

        if ($me->hasPermission('safety_stations.view')) {
            $groups[] = ['Eyewash and spill kits', route('safety-stations.index', ['tab' => 'all', 'q' => $term]), SafetyStation::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'location'))
                ->with('building')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (SafetyStation $station): array => [
                    'title' => "{$station->reference} · ".(SafetyStation::KINDS[$station->kind] ?? $station->kind),
                    'detail' => $station->retired_on ? 'Retired' : $station->place(),
                    'url' => route('safety-stations.show', $station),
                ])];
        }

        if ($me->hasPermission('fire_safety.view')) {
            // Only each building's current assessment; older ones are history.
            $groups[] = ['Fire risk assessments', route('fire-risk.index'), FireRiskAssessment::currentByBuilding()->load('building')
                ->filter(fn (FireRiskAssessment $assessment): bool => str_contains(mb_strtolower($assessment->building->name.' '.$assessment->assessor), mb_strtolower($term)))
                ->sortBy(fn (FireRiskAssessment $assessment): string => $assessment->building->name)->take($perGroup)
                ->map(fn (FireRiskAssessment $assessment): array => [
                    'title' => "{$assessment->building->name} · ".(FireRiskAssessment::RISK_LEVELS[$assessment->risk_level] ?? $assessment->risk_level).' risk',
                    'detail' => 'Assessed '.$assessment->assessed_on->format('j M Y').' · review by '.$assessment->reviewDueOn()->format('j M Y'),
                    'url' => route('fire-risk.show', $assessment),
                ])];
        }

        if ($me->hasPermission('building_certificates.view')) {
            $groups[] = ['Building certificates', route('building-certificates.index', ['tab' => 'all', 'q' => $term]), BuildingCertificate::current()
                ->filter(fn (BuildingCertificate $certificate): bool => str_contains(mb_strtolower(implode(' ', [$certificate->building->name, $certificate->label(), $certificate->reference])), mb_strtolower($term)))
                ->sortBy(fn (BuildingCertificate $certificate): string => $certificate->building->name.$certificate->label())->take($perGroup)
                ->map(fn (BuildingCertificate $certificate): array => [
                    'title' => "{$certificate->building->name} · {$certificate->label()}",
                    'detail' => 'Expires '.$certificate->expires_on->format('j M Y'),
                    'url' => route('building-certificates.show', $certificate),
                ])];
        }

        if ($me->hasPermission('racking.view')) {
            $groups[] = ['Racking', route('racking.index', ['tab' => 'all', 'q' => $term]), RackingRun::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'description'))
                ->with('warehouse')->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (RackingRun $run): array => [
                    'title' => "Run {$run->reference}",
                    'detail' => $run->retired_on ? 'Retired' : collect([$run->warehouse?->name, $run->description])->filter()->implode(' · '),
                    'url' => route('racking.show', $run),
                ])];
        }

        if ($me->hasPermission('forklifts.view')) {
            $groups[] = ['Forklifts', route('forklifts.index'), Forklift::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'reference'), 'make_model'))
                ->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (Forklift $forklift): array => [
                    'title' => $forklift->label(),
                    'detail' => $forklift->retired_on ? 'Retired' : (string) $forklift->make_model,
                    'url' => route('forklifts.show', $forklift),
                ])];
        }

        if ($me->hasPermission('lev.view')) {
            $groups[] = ['Extraction (LEV)', route('lev.index', ['tab' => 'all', 'q' => $term]), LevSystem::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'reference'), 'name'), 'controls'))
                ->orderByRaw('retired_on is not null')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (LevSystem $system): array => [
                    'title' => "{$system->reference} · {$system->name}",
                    'detail' => $system->retired_on ? 'Retired' : $system->controls,
                    'url' => route('lev.show', $system),
                ])];
        }

        if ($me->hasPermission('safety_roles.view')) {
            // Who the first aiders and fire marshals are, by their name or the role's.
            $groups[] = ['Safety roles', route('safety-roles.index'), SafetyRoleHolder::query()
                ->where(fn (Builder $query) => $query
                    ->whereIn('user_id', User::query()->whereRaw('lower(name) like ? escape \'!\'', [$like])->limit(50)->pluck('id'))
                    ->orWhereHas('role', fn (Builder $role) => $role->whereRaw('lower(name) like ? escape \'!\'', [$like])))
                ->with(['user', 'role', 'building'])->orderBy('id')->limit($perGroup)->get()
                ->map(fn (SafetyRoleHolder $holder): array => [
                    'title' => "{$holder->user->name} · {$holder->role->name}",
                    'detail' => $holder->building->name,
                    'url' => route('safety-roles.index'),
                ])];
        }

        if ($me->hasPermission('right_to_work.view')) {
            // HR: anyone by name, with where their right-to-work check stands.
            $groups[] = ['Right to work', route('right-to-work.index', ['tab' => 'all', 'q' => $term]), User::query()
                ->whereRaw('lower(name) like ? escape \'!\'', [$like])->with('lastRightToWorkCheck')->orderBy('name')->limit($perGroup)->get()
                ->map(fn (User $person): array => [
                    'title' => $person->name,
                    'detail' => match (RightToWorkController::statusOf($person)) {
                        'missing' => 'No check on file',
                        'expired' => 'Permission ran out',
                        'due' => 'Follow-up due',
                        default => 'Checked '.$person->lastRightToWorkCheck->checked_on->format('j M Y'),
                    },
                    'url' => route('right-to-work.show', $person),
                ])];
        }

        if ($me->hasPermission('driving_licences.view')) {
            // People with a licence check on file.
            $groups[] = ['Driver checks', route('driving-licences.index'), User::query()
                ->whereRaw('lower(name) like ? escape \'!\'', [$like])->whereHas('lastDrivingLicenceCheck')->with('lastDrivingLicenceCheck')->orderBy('name')->limit($perGroup)->get()
                ->map(fn (User $person): array => [
                    'title' => $person->name,
                    'detail' => 'Last checked '.$person->lastDrivingLicenceCheck->checked_on->format('j M Y').($person->lastDrivingLicenceCheck->valid ? '' : ' · must not drive'),
                    'url' => route('driving-licences.show', $person),
                ])];
        }

        if ($me->hasPermission('probation.view_all')) {
            // HR: probations by the new starter's name.
            $groups[] = ['Probation', route('probation.index'), Probation::query()
                ->whereIn('user_id', User::query()->whereRaw('lower(name) like ? escape \'!\'', [$like])->limit(50)->pluck('id'))
                ->with(['user', 'reviews'])->orderByDesc('starts_on')->limit($perGroup)->get()
                ->map(fn (Probation $probation): array => [
                    'title' => $probation->user->name,
                    'detail' => $probation->outcome === null ? 'Ends '.$probation->ends_on->format('j M Y') : Probation::OUTCOMES[$probation->outcome].' '.$probation->closed_on->format('j M Y'),
                    'url' => route('probation.show', $probation),
                ])];
        }

        if ($me->hasPermission('health_surveillance.view')) {
            // HR: people enrolled for health surveillance.
            $groups[] = ['Health surveillance', route('health-surveillance.index', ['tab' => 'all']), User::query()
                ->whereRaw('lower(name) like ? escape \'!\'', [$like])->whereIn('id', HealthSurveillanceEnrolment::query()->select('user_id'))->orderBy('name')->limit($perGroup)->get(['id', 'name'])
                ->map(fn (User $person): array => [
                    'title' => $person->name,
                    'detail' => HealthSurveillanceEnrolment::whereBelongsTo($person)->pluck('kind')->map(fn (string $kind): string => HealthSurveillanceCheck::kindLabel($kind))->implode(', '),
                    'url' => route('health-surveillance.show', $person),
                ])];
        }

        if ($me->hasPermission('training_requests.manage')) {
            // Training administrators: requests by course, title or who asked.
            $groups[] = ['Training requests', route('training-requests.index', ['tab' => 'all']), TrainingRequest::query()
                ->where(fn (Builder $query) => $lower($query, 'title')
                    ->orWhereIn('training_course_id', TrainingCourse::query()->whereRaw('lower(name) like ? escape \'!\'', [$like])->limit(50)->pluck('id'))
                    ->orWhereIn('user_id', User::query()->whereRaw('lower(name) like ? escape \'!\'', [$like])->limit(50)->pluck('id')))
                ->with(['user', 'course'])->latest('id')->limit($perGroup)->get()
                ->map(fn (TrainingRequest $request): array => [
                    'title' => "{$request->user->name} · {$request->name()}",
                    'detail' => TrainingRequest::STATUSES[$request->status] ?? $request->status,
                    'url' => route('training-requests.show', $request),
                ])];
        }

        if ($me->hasPermission('knowledge_base.view')) {
            // Published how-to articles with every word in the title, summary or text.
            $groups[] = ['Knowledge base', route('kb.index', ['q' => $term]), KbArticle::published()->matching($term)
                ->orderBy('title')->limit($perGroup)->get(['id', 'title', 'category', 'summary'])
                ->map(fn (KbArticle $article): array => [
                    'title' => $article->title,
                    'detail' => $article->category.($article->summary ? " · {$article->summary}" : ''),
                    'url' => route('kb.show', $article),
                ])];
        }

        if ($me->hasPermission('events.view')) {
            // Events by title or place, latest first.
            $groups[] = ['Events', route('events.index'), CompanyEvent::query()
                ->where(fn (Builder $query) => $lower($query, 'title')->orWhereRaw('lower(location) like ? escape \'!\'', [$like]))
                ->orderByDesc('starts_at')->limit($perGroup)->get()
                ->map(fn (CompanyEvent $event): array => [
                    'title' => $event->title,
                    'detail' => $event->starts_at->format('D j M Y, H:i').($event->location ? " · {$event->location}" : '').($event->cancelled_at ? ' · cancelled' : ''),
                    'url' => route('events.show', $event),
                ])];
        }

        if ($me->hasPermission('after_hours.approve')) {
            // Requests still standing; past and declined ones are history.
            $tonightUntil = AfterHoursRequest::tonight()[1];
            $groups[] = ['Out of hours', route('after-hours.index'), AfterHoursRequest::query()
                ->live()->where('ends_at', '>', now())
                ->where(fn (Builder $query) => $query->where(fn (Builder $inner) => $lower($lower($inner, 'reason'), 'area'))
                    ->orWhereIn('user_id', User::query()->whereRaw('lower(name) like ? escape \'!\'', [$like])->limit(50)->pluck('id')))
                ->with(['user', 'building'])->orderBy('starts_at')->limit($perGroup)->get()
                ->map(fn (AfterHoursRequest $request): array => [
                    'title' => "{$request->user->name} · {$request->reason}",
                    'detail' => $request->when().' · '.AfterHoursRequest::STATUSES[$request->status],
                    'url' => route('after-hours.index', ['tab' => match (true) {
                        $request->status === 'pending' => 'pending',
                        $request->starts_at->lt($tonightUntil) => 'tonight',
                        default => 'upcoming',
                    }]).'#request-'.$request->id,
                ])];
        }

        if ($me->hasPermission('contractors.view')) {
            // Contractor visits by company or contact, latest first.
            $groups[] = ['Contractors', route('contractors.index', ['tab' => 'all']), ContractorVisit::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'company'), 'contact_name'))
                ->orderByDesc('signed_in_at')->limit($perGroup)->get()
                ->map(fn (ContractorVisit $visit): array => [
                    'title' => $visit->company.($visit->contact_name ? " · {$visit->contact_name}" : ''),
                    'detail' => 'In '.$visit->signed_in_at->format('j M Y, H:i').($visit->signed_out_at ? '' : ' · on site'),
                    'url' => $me->hasPermission('contractors.edit') ? route('contractors.edit', $visit) : route('contractors.index', ['tab' => 'all']),
                ])];
        }

        if ($me->hasPermission('penalty_charges.view')) {
            // Penalty charges by reference, registration or street; drivers only find their own.
            $groups[] = ['Penalty charges', route('penalty-charges.index', ['tab' => 'all']), PenaltyCharge::query()
                ->visibleTo($me)
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'reference'), 'registration'), 'location'))
                ->orderByDesc('issued_on')->limit($perGroup)->get()
                ->map(fn (PenaltyCharge $charge): array => [
                    'title' => "{$charge->reference} · {$charge->registration}",
                    'detail' => $charge->issued_on->format('j M Y').' · '.PurchaseOrder::money($charge->amountDueCents()).' · '.(PenaltyCharge::STATUSES[$charge->status] ?? $charge->status),
                    'url' => $me->hasPermission('penalty_charges.edit') ? route('penalty-charges.edit', $charge) : route('penalty-charges.index', ['tab' => 'all']),
                ])];
        }

        if ($me->hasPermission('alarms.view')) {
            // Alarm activations by zone or notes, latest first.
            $groups[] = ['Alarm activations', route('alarms.index'), AlarmActivation::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'zone'), 'notes'))
                ->with('building')->orderByDesc('activated_at')->limit($perGroup)->get()
                ->map(fn (AlarmActivation $activation): array => [
                    'title' => ($activation->building?->name ?? 'Unknown building').($activation->zone ? " · {$activation->zone}" : ''),
                    'detail' => $activation->activated_at->format('D j M Y, H:i').' · '.$activation->causeLabel(),
                    'url' => $me->hasPermission('alarms.edit') ? route('alarms.edit', $activation) : route('alarms.index'),
                ])];
        }

        if ($me->hasPermission('cctv.view')) {
            // CCTV requests by camera or details; only those the searcher may open.
            $groups[] = ['CCTV requests', route('cctv.index', ['tab' => 'all']), CctvRequest::query()
                ->visibleTo($me)
                ->where(fn (Builder $query) => $lower($lower($query, 'cameras'), 'details'))
                ->orderByDesc('created_at')->limit($perGroup)->get()
                ->map(fn (CctvRequest $cctv): array => [
                    'title' => "{$cctv->cameras} · {$cctv->reasonLabel()}",
                    'detail' => $cctv->footage_from->format('j M Y, H:i').' · '.$cctv->statusLabel(),
                    'url' => route('cctv.show', $cctv),
                ])];
        }

        if ($me->hasPermission('discrepancies.view')) {
            // Delivery discrepancies by item, details or the supplier's reference.
            $groups[] = ['Delivery discrepancies', route('discrepancies.index', ['tab' => 'all']), DeliveryDiscrepancy::query()->with('supplier')
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'item'), 'details'), 'supplier_reference'))
                ->orderByDesc('received_on')->limit($perGroup)->get()
                ->map(fn (DeliveryDiscrepancy $discrepancy): array => [
                    'title' => $discrepancy->item,
                    'detail' => ($discrepancy->supplier?->name ?? 'No supplier').' · '.DeliveryDiscrepancy::KINDS[$discrepancy->kind].' · '.DeliveryDiscrepancy::STATUSES[$discrepancy->status],
                    'url' => $me->hasPermission('discrepancies.edit') ? route('discrepancies.edit', $discrepancy) : route('discrepancies.index', ['tab' => 'all']),
                ])];
        }

        if ($me->hasPermission('supplier_returns.view')) {
            // Supplier returns by number, the supplier's return number, tracking or what's going back.
            $number = preg_match('/^rtn-?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Supplier returns', route('supplier-returns.index', ['tab' => 'all']), SupplierReturn::query()->with('supplier')
                ->where(fn (Builder $builder) => $lower($lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'rma_reference'), 'tracking_number'), 'notes')
                    ->orWhereHas('lines', fn (Builder $lines) => $lines->whereRaw('lower(description) like ? escape \'!\'', [$like])))
                ->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (SupplierReturn $return): array => [
                    'title' => "{$return->number()} · {$return->supplier->name}",
                    'detail' => SupplierReturn::REASONS[$return->reason].' · '.SupplierReturn::STATUSES[$return->status],
                    'url' => route('supplier-returns.show', $return),
                ])];
        }

        if ($me->hasPermission('customer_returns.view')) {
            // Customer returns by number, customer, their order number or the item.
            $number = preg_match('/^cr-?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Customer returns', route('customer-returns.index', ['tab' => 'all']), CustomerReturn::query()
                ->where(fn (Builder $builder) => $lower($lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'customer'), 'order_reference'), 'item'))
                ->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (CustomerReturn $return): array => [
                    'title' => "{$return->number()} · {$return->customer}",
                    'detail' => "{$return->quantity} × {$return->item} · ".CustomerReturn::STATUSES[$return->status],
                    'url' => route('customer-returns.show', $return),
                ])];
        }

        if ($me->hasPermission('couriers.view')) {
            // Courier bookings by number, recipient, postcode or tracking number; people find their own.
            $number = preg_match('/^cb-?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Couriers', route('couriers.index', ['tab' => 'all']), CourierBooking::query()
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($lower($lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'recipient'), 'postcode'), 'tracking_number'), 'contents'))
                ->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (CourierBooking $booking): array => [
                    'title' => "{$booking->number()} · {$booking->recipient}",
                    'detail' => $booking->postcode.' · '.CourierBooking::STATUSES[$booking->status].($booking->tracking_number ? " · {$booking->tracking_number}" : ''),
                    'url' => route('couriers.show', $booking),
                ])];
        }

        if ($me->hasPermission('yard.view')) {
            // Trailers by number, haulier or seal, those in the yard first.
            $groups[] = ['Yard trailers', route('yard.index'), YardTrailer::query()->with('building')
                ->where(fn (Builder $builder) => $lower($lower($lower($lower($builder, 'trailer_number'), 'haulier'), 'seal_number'), 'departure_seal'))
                ->orderByRaw('case when departed_at is null then 0 else 1 end')->orderByDesc('arrived_at')->limit($perGroup)->get()
                ->map(fn (YardTrailer $trailer): array => [
                    'title' => "{$trailer->trailer_number} · {$trailer->haulier}",
                    'detail' => $trailer->isOnYard() ? 'In the yard at '.$trailer->building?->name.' since '.$trailer->arrived_at->format('j M, H:i') : 'Left '.$trailer->departed_at->format('j M Y, H:i'),
                    'url' => $trailer->isOnYard() ? route('yard.index').'#trailer-'.$trailer->id : route('yard.index', ['tab' => 'history']),
                ])];
        }

        if ($me->hasPermission('stock.view')) {
            // Batches by lot number, for a recall.
            $groups[] = ['Stock batches', route('stock.batches.expiring'), StockBatch::query()->with(['item', 'warehouse'])
                ->where(fn (Builder $builder) => $lower($builder, 'lot_number'))
                ->orderBy('expires_on')->limit($perGroup)->get()
                ->map(fn (StockBatch $batch): array => [
                    'title' => "Lot {$batch->lot_number} · {$batch->item->name}",
                    'detail' => "{$batch->quantity} left in {$batch->warehouse->name} · expires ".$batch->expires_on->format('j M Y'),
                    'url' => route('stock.show', $batch->item),
                ])];
        }

        if ($me->hasPermission('purchase_requests.view')) {
            // Purchase requests by number, item or what it's for; people find their own.
            $number = preg_match('/^req-?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Purchase requests', route('purchase-requests.index', ['tab' => $me->hasPermission('purchase_requests.manage') ? 'all' : 'mine']), PurchaseRequest::query()->with('requestedBy')
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'item'), 'reason'))
                ->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (PurchaseRequest $purchase): array => [
                    'title' => "{$purchase->number()} · {$purchase->item}",
                    'detail' => ($purchase->requestedBy?->name ?? 'Unknown').' · '.PurchaseRequest::STATUSES[$purchase->status],
                    'url' => route('purchase-requests.show', $purchase),
                ])];
        }

        if ($me->hasPermission('card_transactions.view')) {
            // Company card lines by merchant or what they were for; holders find their own.
            $groups[] = ['Card payments', route('company-cards.index', ['tab' => 'all']), CardTransaction::query()->with('card')
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($lower($builder, 'merchant'), 'purpose'))
                ->orderByDesc('spent_on')->limit($perGroup)->get()
                ->map(fn (CardTransaction $line): array => [
                    'title' => "{$line->merchant} · {$line->amount()}",
                    'detail' => ($line->card?->label() ?? 'Card').' · '.$line->spent_on->format('j M Y').' · '.CardTransaction::STATUSES[$line->status],
                    'url' => route('company-cards.lines.show', $line),
                ])];
        }

        if ($me->hasPermission('subscriptions.view')) {
            // Software subscriptions by name or vendor.
            $groups[] = ['Subscriptions', route('subscriptions.index'), SoftwareSubscription::query()
                ->where(fn (Builder $builder) => $lower($lower($builder, 'name'), 'vendor'))
                ->orderBy('name')->limit($perGroup)->get()
                ->map(fn (SoftwareSubscription $subscription): array => [
                    'title' => $subscription->name.($subscription->vendor ? " · {$subscription->vendor}" : ''),
                    'detail' => $subscription->status === 'active' ? 'Renews '.$subscription->renews_on->format('j M Y') : 'Cancelled',
                    'url' => $me->hasPermission('subscriptions.edit') ? route('subscriptions.edit', $subscription) : route('subscriptions.index', ['tab' => $subscription->status]),
                ])];
        }

        if ($me->hasPermission('insurance.view')) {
            // Policies by insurer, broker, policy number or cover, or a claim's reference or description.
            $groups[] = ['Insurance', route('insurance.index'), InsurancePolicy::query()
                ->where(fn (Builder $builder) => $lower($lower($lower($lower($builder, 'insurer'), 'broker'), 'policy_number'), 'cover')
                    ->orWhereHas('claims', fn (Builder $claims) => $claims->where(fn (Builder $match) => $lower($lower($match, 'claim_reference'), 'description'))))
                ->orderBy('ends_on')->limit($perGroup)->get()
                ->map(fn (InsurancePolicy $policy): array => [
                    'title' => $policy->label(),
                    'detail' => $policy->policy_number.' · '.($policy->isExpired() ? 'Ended ' : 'Renews ').$policy->ends_on->format('j M Y'),
                    'url' => route('insurance.show', $policy),
                ])];
        }

        if ($me->hasPermission('gifts.view')) {
            // Gifts and hospitality by who they were from or for, or what they were; people find their own.
            $groups[] = ['Gifts and hospitality', route('gifts.index', ['tab' => $me->hasPermission('gifts.manage') ? 'all' : 'mine']), Gift::query()->with('user')
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($lower($builder, 'counterparty'), 'description'))
                ->orderByDesc('occurred_on')->limit($perGroup)->get()
                ->map(fn (Gift $gift): array => [
                    'title' => $gift->title(),
                    'detail' => ($gift->user?->name ?? 'Unknown').' · '.$gift->occurred_on->format('j M Y').' · '.$gift->statusLabel(),
                    'url' => route('gifts.show', $gift),
                ])];
        }

        if ($me->hasPermission('interests.view')) {
            // Declarations of interest by who they're with or the details; people find their own.
            $manages = $me->hasPermission('interests.manage');
            $groups[] = ['Declarations of interest', route('interests.index', ['tab' => $manages ? 'current' : 'mine']), InterestDeclaration::query()->with('user')
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($lower($builder, 'party'), 'details'))
                ->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (InterestDeclaration $declaration): array => [
                    'title' => "{$declaration->party} · {$declaration->kindLabel()}",
                    'detail' => ($declaration->user?->name ?? 'Unknown').' · '.($declaration->isCurrent() ? 'Current' : 'Ended').' · '.($declaration->isReviewed() ? 'Reviewed' : 'To review'),
                    'url' => route('interests.index', ['tab' => $manages ? ($declaration->isCurrent() ? 'current' : 'ended') : 'mine']),
                ])];
        }

        // Governance registers; a number such as DSR-0004, BR-0002 or CMP-0012 finds that one.
        $numbered = fn (string $prefix): ?int => preg_match('/^'.$prefix.'-?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;

        if ($me->hasPermission('data_requests.view')) {
            // Data requests by number, who made them or what they asked for.
            $number = $numbered('dsr');
            $groups[] = ['Data requests', route('data-requests.index'), DataRequest::query()
                ->where(fn (Builder $builder) => $lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'requester_name'), 'details'))
                ->orderByDesc('received_on')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (DataRequest $request): array => [
                    'title' => "{$request->reference()} · {$request->requester_name}",
                    'detail' => $request->kindLabel().' · '.$request->statusLabel().($request->status === 'open' && $request->dueOn() ? ' · due '.$request->dueOn()->format('j M Y') : ''),
                    'url' => route('data-requests.show', $request),
                ])];
        }

        if ($me->hasPermission('breaches.view')) {
            // Data breaches by number or title; people find the ones they reported.
            $number = $numbered('br');
            $manages = $me->hasPermission('breaches.manage');
            $groups[] = ['Data breaches', route('data-breaches.index', ['tab' => $manages ? 'open' : 'mine']), DataBreach::query()
                ->visibleTo($me)
                ->where(fn (Builder $builder) => $lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'title'))
                ->orderByDesc('discovered_at')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (DataBreach $breach): array => [
                    'title' => "{$breach->reference()} · {$breach->title}",
                    'detail' => 'Found '.$breach->discovered_at->format('j M Y').' · '.($breach->isOpen() ? 'Open' : 'Closed'),
                    'url' => route('data-breaches.show', $breach),
                ])];
        }

        if ($me->hasPermission('retention.view')) {
            // Retention rules by the record or why it's kept.
            $groups[] = ['Records retention', route('retention.index'), RetentionRule::query()
                ->where(fn (Builder $builder) => $lower($lower($builder, 'record'), 'reason'))
                ->orderBy('record')->limit($perGroup)->get()
                ->map(fn (RetentionRule $rule): array => [
                    'title' => $rule->record,
                    'detail' => $rule->categoryLabel().' · '.$rule->keepLabel(),
                    'url' => route('retention.show', $rule),
                ])];
        }

        if ($me->hasPermission('whistleblowing.view')) {
            // Concerns by reference or title, for those who handle them; anyone else
            // only finds the ones they raised in their own name. Never by who raised it.
            $handles = $me->hasPermission('whistleblowing.manage');
            $groups[] = ['Whistleblowing', route('whistleblowing.index'), WhistleblowingReport::query()
                ->when(! $handles, fn (Builder $mine) => $mine->where('reporter_id', $me->id)->where('anonymous', false))
                ->where(fn (Builder $builder) => $lower($lower($builder, 'reference'), 'summary'))
                ->orderByDesc('created_at')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (WhistleblowingReport $report): array => [
                    'title' => "{$report->reference} · {$report->summary}",
                    'detail' => $report->categoryLabel().' · '.$report->statusLabel(),
                    'url' => route('whistleblowing.show', $report),
                ])];
        }

        if ($me->hasPermission('complaints.view')) {
            // Complaints by number, who complained or what about.
            $number = $numbered('cmp');
            $groups[] = ['Complaints', route('complaints.index'), Complaint::query()
                ->where(fn (Builder $builder) => $lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'complainant'), 'summary'))
                ->orderByDesc('received_on')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (Complaint $complaint): array => [
                    'title' => "{$complaint->reference()} · {$complaint->summary}",
                    'detail' => $complaint->complainant.' · '.$complaint->statusLabel(),
                    'url' => route('complaints.show', $complaint),
                ])];
        }

        if ($me->hasPermission('audits.view')) {
            // Internal audits by title, standard or scope.
            $groups[] = ['Internal audits', route('audits.index'), Audit::query()
                ->where(fn (Builder $builder) => $lower($lower($lower($builder, 'title'), 'standard'), 'scope'))
                ->orderByDesc('planned_on')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (Audit $audit): array => [
                    'title' => $audit->title,
                    'detail' => $audit->statusLabel().' · '.($audit->done_on ?? $audit->planned_on)->format('j M Y'),
                    'url' => route('audits.show', $audit),
                ])];
        }

        if ($me->hasPermission('legal.view')) {
            // Legal requirements by title or how they apply.
            $groups[] = ['Legal register', route('legal.index'), LegalRequirement::query()->with('latestEvaluation')
                ->where(fn (Builder $builder) => $lower($lower($builder, 'title'), 'applies_how'))
                ->orderBy('title')->limit($perGroup)->get()
                ->map(fn (LegalRequirement $requirement): array => [
                    'title' => $requirement->title,
                    'detail' => $requirement->areaLabel().' · '.($requirement->latestEvaluation?->resultLabel() ?? 'Not evaluated yet'),
                    'url' => route('legal.show', $requirement),
                ])];
        }

        if ($me->hasPermission('continuity.view')) {
            // Continuity plans by title or scenario.
            $groups[] = ['Continuity plans', route('continuity.index'), ContinuityPlan::query()->with('latestExercise')
                ->where(fn (Builder $builder) => $lower($lower($builder, 'title'), 'scenario'))
                ->orderBy('title')->limit($perGroup)->get()
                ->map(fn (ContinuityPlan $plan): array => [
                    'title' => $plan->title,
                    'detail' => 'Back within '.$plan->recoveryLabel().' · '.($plan->isTestDue() ? 'test due' : 'next test by '.$plan->testDueOn()->format('j M Y')),
                    'url' => route('continuity.show', $plan),
                ])];
        }

        if ($me->hasPermission('changes.view')) {
            // Change requests by number, title or system.
            $number = $numbered('chg');
            $groups[] = ['Change requests', route('changes.index', ['tab' => 'past']), ChangeRequest::query()
                ->where(fn (Builder $builder) => $lower($lower($builder->when($number !== null, fn (Builder $byNumber) => $byNumber->orWhere('id', $number)), 'title'), 'system'))
                ->orderByDesc('starts_at')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (ChangeRequest $change): array => [
                    'title' => "{$change->reference()} · {$change->title}",
                    'detail' => $change->system.' · '.$change->statusLabel(),
                    'url' => route('changes.show', $change),
                ])];
        }

        // Access reviews by system: all of them for those who can see them, otherwise the ones I review.
        $groups[] = ['Access reviews', route('access-reviews.index'), AccessReview::query()->visibleTo($me)
            ->where(fn (Builder $query) => $lower($query, 'system'))
            ->orderByDesc('due_on')->orderByDesc('id')->limit($perGroup)->get()
            ->map(fn (AccessReview $review): array => [
                'title' => "{$review->system} access review",
                'detail' => $review->isOpen() ? 'Due '.$review->due_on->format('j M Y').($review->isOverdue() ? ' · overdue' : '') : 'Done '.$review->completed_on?->format('j M Y'),
                'url' => route('access-reviews.show', $review),
            ])];

        if ($me->hasPermission('renewals.view')) {
            // Domains and certificates by name, provider or what they're for.
            $groups[] = ['Domains and certificates', route('renewals.index'), ItRenewal::query()
                ->where(fn (Builder $builder) => $lower($lower($lower($builder, 'name'), 'provider'), 'used_for'))
                ->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('expires_on')->limit($perGroup)->get()
                ->map(fn (ItRenewal $renewal): array => [
                    'title' => $renewal->name,
                    'detail' => $renewal->kindLabel().' · '.match (true) {
                        ! $renewal->isActive() => 'Retired',
                        $renewal->isExpired() => 'Expired '.$renewal->expires_on->format('j M Y'),
                        default => 'Expires '.$renewal->expires_on->format('j M Y'),
                    },
                    'url' => route('renewals.show', $renewal),
                ])];
        }

        if ($me->hasPermission('backups.view')) {
            // Backups by name, what they cover or where they go.
            $groups[] = ['Backups', route('backups.index'), BackupJob::query()->with(['latestBackupCheck', 'latestRestoreTest'])
                ->where(fn (Builder $builder) => $lower($lower($lower($builder, 'name'), 'covers'), 'destination'))
                ->orderBy('status')->orderBy('name')->limit($perGroup)->get()
                ->map(fn (BackupJob $job): array => [
                    'title' => $job->name,
                    'detail' => match (true) {
                        ! $job->isActive() => 'Retired',
                        $job->isFailing() => 'Failing · '.$job->destination,
                        default => $job->frequencyLabel().' · '.$job->destination,
                    },
                    'url' => route('backups.show', $job),
                ])];
        }

        if ($me->hasPermission('outages.view')) {
            // Outages by service or what was seen.
            $groups[] = ['Service outages', route('outages.index', ['tab' => 'past']), ServiceOutage::query()
                ->where(fn (Builder $builder) => $lower($lower($builder, 'service'), 'summary'))
                ->orderByDesc('started_at')->orderByDesc('id')->limit($perGroup)->get()
                ->map(fn (ServiceOutage $outage): array => [
                    'title' => "{$outage->service} · {$outage->summary}",
                    'detail' => match ($outage->status) {
                        'open' => $outage->impactLabel().' since '.$outage->started_at->format('j M H:i'),
                        'dismissed' => 'Not an outage',
                        default => 'Resolved '.$outage->resolved_at?->format('j M Y'),
                    },
                    'url' => route('outages.show', $outage),
                ])];
        }

        if ($me->hasPermission('fgas.view')) {
            // F-gas units by reference, name, refrigerant or where they are.
            $groups[] = ['F-gas', route('fgas.index', ['tab' => 'all', 'q' => $term]), FgasUnit::query()
                ->where(fn (Builder $builder) => $lower($lower($lower($lower($builder, 'reference'), 'name'), 'refrigerant'), 'location'))
                ->orderByRaw('case when retired_on is null then 0 else 1 end')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (FgasUnit $unit): array => [
                    'title' => "{$unit->reference} · {$unit->name}",
                    'detail' => $unit->retired_on ? 'Retired' : $unit->refrigerant.' · '.number_format($unit->tonnesCo2e(), 2).' t CO2e',
                    'url' => route('fgas.show', $unit),
                ])];
        }

        if ($me->hasPermission('pressure.view')) {
            // Pressure systems by reference, name or where they are.
            $groups[] = ['Pressure systems', route('pressure.index', ['tab' => 'all', 'q' => $term]), PressureSystem::query()->with('lastExamination')
                ->where(fn (Builder $builder) => $lower($lower($lower($builder, 'reference'), 'name'), 'location'))
                ->orderByRaw('case when retired_on is null then 0 else 1 end')->orderBy('reference')->limit($perGroup)->get()
                ->map(fn (PressureSystem $system): array => [
                    'title' => "{$system->reference} · {$system->name}",
                    'detail' => match ($system->status()) {
                        'retired' => 'Retired',
                        'unsafe' => 'Do not use',
                        default => $system->kindLabel(),
                    },
                    'url' => route('pressure.show', $system),
                ])];
        }

        return collect($groups)
            ->filter(fn (array $group): bool => $group[2]->isNotEmpty())
            ->map(fn (array $group): array => ['label' => $group[0], 'more' => $group[2]->count() >= $perGroup ? $group[1] : null, 'items' => $group[2]->values()->all()])
            ->values()->all();
    }
}
