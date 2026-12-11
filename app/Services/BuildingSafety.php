<?php

namespace App\Services;

use App\Models\AsbestosItem;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\Defibrillator;
use App\Models\EmergencyLight;
use App\Models\FgasUnit;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Ladder;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\PatAppliance;
use App\Models\PressureSystem;
use App\Models\SafetyStation;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One building's safety records: for each register the viewer may see and
 * that holds something in this building, how many items there are, which
 * need attention now (with a link to each) and how many are due soon.
 */
final class BuildingSafety
{
    /** How each register's problem statuses read on the building page. */
    public const STATUS_LABELS = [
        'overdue' => 'Overdue',
        'never' => 'Never checked',
        'failed' => 'Failed',
        'unsafe' => 'Unsafe',
        'repair_overdue' => 'Repair overdue',
        'repairs' => 'Repairs late',
        'no_scheme' => 'No written scheme',
        'leak' => 'Leak found',
        'expired' => 'Expired',
        'damaged' => 'Damaged',
        'unsatisfactory' => 'Unsatisfactory',
        'missing' => 'No assessment',
        'actions_overdue' => 'Actions overdue',
    ];

    public function __construct(private Building $building, private User $viewer) {}

    /**
     * @return list<array{label: string, url: string, total: int, attention: list<array{name: string, status: string, url: string}>, soon: int}>
     */
    public function registers(): array
    {
        $id = $this->building->id;
        $registers = [];

        if ($this->viewer->can('fire_safety.view')) {
            $registers[] = $this->fireRiskAssessment();
            $registers[] = $this->register('Extinguishers', route('fire-safety.index'), FireExtinguisher::where('building_id', $id)->orderBy('code')->get(),
                ['overdue'], ['soon'], fn (FireExtinguisher $item): string => $this->name($item->code, $item->location), fn (): string => route('fire-safety.index'),
                fn (FireExtinguisher $item): string => $item->serviceState());
            $registers[] = $this->register('Emergency lighting', route('emergency-lighting.index'), EmergencyLight::inUse()->with(['lastTest', 'lastAnnualTest'])->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'never', 'overdue'], ['due'], fn (EmergencyLight $item): string => $this->name($item->reference, $item->location), fn (EmergencyLight $item): string => route('emergency-lighting.show', $item));
            $registers[] = $this->register('Fire doors', route('fire-doors.index'), FireDoor::inUse()->with('lastInspection')->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'never', 'overdue'], ['due'], fn (FireDoor $item): string => $this->name($item->reference, $item->location), fn (FireDoor $item): string => route('fire-doors.show', $item));
        }

        if ($this->viewer->can('building_certificates.view')) {
            $certificates = BuildingCertificate::where('building_id', $id)->orderByDesc('issued_on')->orderByDesc('id')->get()->unique('kind')->values();
            $registers[] = $this->register('Certificates', route('building-certificates.index'), $certificates, ['expired', 'unsatisfactory'], ['expiring'],
                fn (BuildingCertificate $item): string => $item->label(), fn (BuildingCertificate $item): string => route('building-certificates.show', $item));
        }

        if ($this->viewer->can('asbestos.view')) {
            $registers[] = $this->register('Asbestos', route('asbestos.index'), AsbestosItem::inPlace()->with('lastInspection')->where('building_id', $id)->orderBy('reference')->get(),
                ['damaged', 'overdue'], ['due'], fn (AsbestosItem $item): string => $this->name($item->reference, $item->location), fn (AsbestosItem $item): string => route('asbestos.show', $item));
        }

        if ($this->viewer->can('lifting.view')) {
            $registers[] = $this->register('Lifting equipment', route('lifting.index'), LiftingEquipment::inUse()->with('lastExamination')->where('building_id', $id)->orderBy('reference')->get(),
                ['unsafe', 'never', 'overdue', 'repair_overdue'], ['due'], fn (LiftingEquipment $item): string => $this->name($item->reference, $item->name), fn (LiftingEquipment $item): string => route('lifting.show', $item));
        }

        if ($this->viewer->can('lev.view')) {
            $registers[] = $this->register('Extraction (LEV)', route('lev.index'), LevSystem::inUse()->with('lastExamination')->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'never', 'overdue'], ['due'], fn (LevSystem $item): string => $this->name($item->reference, $item->name), fn (LevSystem $item): string => route('lev.show', $item));
        }

        if ($this->viewer->can('pressure.view')) {
            $registers[] = $this->register('Pressure systems', route('pressure.index'), PressureSystem::inUse()->with('lastExamination')->where('building_id', $id)->orderBy('reference')->get(),
                ['unsafe', 'repairs', 'no_scheme', 'never', 'overdue'], ['due'], fn (PressureSystem $item): string => $this->name($item->reference, $item->name), fn (PressureSystem $item): string => route('pressure.show', $item));
        }

        if ($this->viewer->can('fgas.view')) {
            $registers[] = $this->register('F-gas', route('fgas.index'), FgasUnit::inUse()->with('lastCheck')->where('building_id', $id)->orderBy('reference')->get(),
                ['leak', 'never', 'overdue'], ['due'], fn (FgasUnit $item): string => $this->name($item->reference, $item->name), fn (FgasUnit $item): string => route('fgas.show', $item));
        }

        if ($this->viewer->can('ladders.view')) {
            $registers[] = $this->register('Ladders', route('ladders.index'), Ladder::inUse()->with('lastInspection')->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'never', 'overdue'], ['due'], fn (Ladder $item): string => $this->name($item->reference, $item->location), fn (Ladder $item): string => route('ladders.show', $item));
        }

        if ($this->viewer->can('defibrillators.view')) {
            $registers[] = $this->register('Defibrillators', route('defibrillators.index'), Defibrillator::inUse()->with('lastCheck')->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'expired', 'never', 'overdue'], ['expiring'], fn (Defibrillator $item): string => $this->name($item->reference, $item->location), fn (Defibrillator $item): string => route('defibrillators.show', $item));
        }

        if ($this->viewer->can('safety_stations.view')) {
            $registers[] = $this->register('Eyewash and spill kits', route('safety-stations.index'), SafetyStation::inUse()->with('lastCheck')->where('building_id', $id)->orderBy('reference')->get(),
                ['failed', 'expired', 'never', 'overdue'], ['due', 'expiring'], fn (SafetyStation $item): string => $this->name($item->reference, $item->location), fn (SafetyStation $item): string => route('safety-stations.show', $item));
        }

        if ($this->viewer->can('pat.view')) {
            $registers[] = $this->register('PAT testing', route('pat.index'), PatAppliance::inUse()->with('lastTest')->where('building_id', $id)->orderBy('asset_code')->get(),
                ['failed', 'overdue'], ['due'], fn (PatAppliance $item): string => $this->name($item->asset_code, $item->description), fn (PatAppliance $item): string => route('pat.show', $item));
        }

        return array_values(array_filter($registers, fn (array $register): bool => $register['total'] > 0 || $register['attention'] !== []));
    }

    /**
     * The building's latest fire risk assessment: missing, review overdue or
     * with actions overdue needs attention; a review due soon counts as soon.
     *
     * @return array{label: string, url: string, total: int, attention: list<array{name: string, status: string, url: string}>, soon: int}
     */
    private function fireRiskAssessment(): array
    {
        $assessment = FireRiskAssessment::with('actions')->where('building_id', $this->building->id)->orderByDesc('assessed_on')->orderByDesc('id')->first()?->loadEarlierOpenActions();
        $attention = [];

        if ($assessment === null) {
            $attention[] = ['name' => 'No fire risk assessment on file', 'status' => self::STATUS_LABELS['missing'], 'url' => route('fire-risk.index')];
        } else {
            $name = 'Assessed '.$assessment->assessed_on->format('j M Y');
            if ($assessment->reviewStatus() === 'overdue') {
                $attention[] = ['name' => $name, 'status' => 'Review overdue', 'url' => route('fire-risk.show', $assessment)];
            }
            if (($overdue = $assessment->overdueActionCount()) > 0) {
                $attention[] = ['name' => "{$overdue} ".str('action')->plural($overdue), 'status' => self::STATUS_LABELS['actions_overdue'], 'url' => route('fire-risk.show', $assessment)];
            }
        }

        return [
            'label' => 'Fire risk assessment',
            'url' => $assessment ? route('fire-risk.show', $assessment) : route('fire-risk.index'),
            'total' => $assessment ? 1 : 0,
            'attention' => $attention,
            'soon' => $assessment?->reviewStatus() === 'due' ? 1 : 0,
        ];
    }

    /**
     * @param  Collection<int, Model>  $items
     * @param  list<string>  $late  statuses that need attention now
     * @param  list<string>  $soon  statuses that are due soon
     * @param  Closure(Model): string  $name
     * @param  Closure(Model): string  $link
     * @param  (Closure(Model): string)|null  $status  defaults to the item's status()
     * @return array{label: string, url: string, total: int, attention: list<array{name: string, status: string, url: string}>, soon: int}
     */
    private function register(string $label, string $url, Collection $items, array $late, array $soon, Closure $name, Closure $link, ?Closure $status = null): array
    {
        $status ??= fn (Model $item): string => $item->status();
        $states = $items->mapWithKeys(fn (Model $item): array => [$item->getKey() => $status($item)]);

        return [
            'label' => $label,
            'url' => $url,
            'total' => $items->count(),
            'attention' => $items->filter(fn (Model $item): bool => in_array($states[$item->getKey()], $late, true))
                ->map(fn (Model $item): array => ['name' => $name($item), 'status' => self::STATUS_LABELS[$states[$item->getKey()]] ?? ucfirst($states[$item->getKey()]), 'url' => $link($item)])
                ->values()->all(),
            'soon' => $states->filter(fn (string $state): bool => in_array($state, $soon, true))->count(),
        ];
    }

    private function name(?string ...$parts): string
    {
        return collect($parts)->filter(fn (?string $part): bool => filled($part))->implode(' · ');
    }
}
