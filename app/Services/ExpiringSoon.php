<?php

namespace App\Services;

use App\Http\Controllers\TrainingController;
use App\Models\BuildingCertificate;
use App\Models\Contract;
use App\Models\Equipment;
use App\Models\ForkliftOperator;
use App\Models\InsurancePolicy;
use App\Models\ItRenewal;
use App\Models\ParkingPermit;
use App\Models\SiteInduction;
use App\Models\SoftwareSubscription;
use App\Models\SupplierCertificate;
use App\Models\TrainingRecord;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Everything with an end date that runs out soon, across the registers the
 * person may see: certificates, contracts, insurance, subscriptions,
 * domains, people's checks and licences, training, inductions, parking
 * permits and warranties.
 *
 * Where a lapsed record is still the one in force (nothing has replaced
 * it), it shows as expired until it is renewed. Insurance that lapsed more
 * than LAPSED_INSURANCE_DAYS ago drops off; for the rest, only what is
 * still to come shows.
 */
class ExpiringSoon
{
    /** The windows that can be chosen, in days. */
    public const WINDOWS = [30, 60, 90];

    public const DEFAULT_WINDOW = 60;

    /** How long a lapsed insurance policy keeps showing. */
    public const LAPSED_INSURANCE_DAYS = 90;

    /**
     * Each source, with what it is called and who may see it.
     *
     * @var array<string, array{label: string, permission: string}>
     */
    public const SOURCES = [
        'building_certificates' => ['label' => 'Building certificates', 'permission' => 'building_certificates.view'],
        'supplier_certificates' => ['label' => 'Supplier certificates', 'permission' => 'suppliers.view'],
        'contracts' => ['label' => 'Contracts', 'permission' => 'contracts.view'],
        'insurance' => ['label' => 'Insurance', 'permission' => 'insurance.view'],
        'subscriptions' => ['label' => 'Software subscriptions', 'permission' => 'subscriptions.view'],
        'renewals' => ['label' => 'Domains and certificates', 'permission' => 'renewals.view'],
        'right_to_work' => ['label' => 'Right to work', 'permission' => 'right_to_work.view'],
        'driving_licences' => ['label' => 'Driving licences', 'permission' => 'driving_licences.view'],
        'forklift_licences' => ['label' => 'Forklift licences', 'permission' => 'forklifts.view'],
        'training' => ['label' => 'Training', 'permission' => 'training.view'],
        'inductions' => ['label' => 'Site inductions', 'permission' => 'inductions.view'],
        'parking' => ['label' => 'Parking permits', 'permission' => 'parking.view'],
        'warranties' => ['label' => 'Equipment warranties', 'permission' => 'equipment.view'],
    ];

    public function __construct(private User $me) {}

    /**
     * The sources this person may see.
     *
     * @return list<string>
     */
    public static function sourcesFor(User $me): array
    {
        return array_keys(array_filter(self::SOURCES, fn (array $source): bool => $me->can($source['permission'])));
    }

    /**
     * What runs out within the next $days days (and what has already run
     * out but is still the one in force), soonest first.
     *
     * @return Collection<int, array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    public function items(int $days, ?string $only = null): Collection
    {
        $until = today()->addDays($days);
        $items = collect();
        foreach (self::sourcesFor($this->me) as $source) {
            if ($only !== null && $only !== $source) {
                continue;
            }
            $items = $items->concat($this->{str($source)->camel()->toString()}($until));
        }

        return $items->sortBy(fn (array $item): string => $item['date']->format('Ymd').mb_strtolower($item['name']))->values();
    }

    /**
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function buildingCertificates(CarbonInterface $until): array
    {
        return BuildingCertificate::current()
            ->filter(fn (BuildingCertificate $certificate): bool => $certificate->expires_on->lte($until))
            ->map(fn (BuildingCertificate $certificate): array => $this->item('building_certificates', $certificate->label(), $certificate->building?->name ?? 'Former building', $certificate->expires_on, route('building-certificates.show', $certificate)))
            ->values()->all();
    }

    /**
     * The newest certificate of each type from each supplier not blocked.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function supplierCertificates(CarbonInterface $until): array
    {
        return SupplierCertificate::with('supplier')->orderByDesc('expires_on')->orderByDesc('id')->get()
            ->unique(fn (SupplierCertificate $certificate): string => $certificate->supplier_id.':'.$certificate->type)
            ->filter(fn (SupplierCertificate $certificate): bool => $certificate->supplier !== null && $certificate->supplier->status !== 'blocked' && $certificate->expires_on->lte($until))
            ->map(fn (SupplierCertificate $certificate): array => $this->item('supplier_certificates', $certificate->typeLabel(), $certificate->supplier->name, $certificate->expires_on, route('suppliers.show', $certificate->supplier)))
            ->values()->all();
    }

    /**
     * Contracts whose current term ends soon: fixed ones end, rolling ones renew.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function contracts(CarbonInterface $until): array
    {
        return Contract::with('supplier')->whereNotNull('ends_on')->get()
            ->reject(fn (Contract $contract): bool => $contract->hasEnded())
            ->filter(fn (Contract $contract): bool => $contract->currentEnd()->lte($until))
            ->map(fn (Contract $contract): array => $this->item(
                'contracts',
                $contract->title,
                collect([
                    $contract->supplier?->name,
                    $contract->auto_renews ? 'Renews by itself' : 'Ends',
                    $contract->notice_days > 0 ? 'notice by '.$contract->noticeBy()->format('j M Y') : null,
                ])->filter()->implode(' · '),
                $contract->currentEnd(),
                route('contracts.show', $contract),
            ))
            ->values()->all();
    }

    /**
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function insurance(CarbonInterface $until): array
    {
        return InsurancePolicy::whereDate('ends_on', '>=', today()->subDays(self::LAPSED_INSURANCE_DAYS))->whereDate('ends_on', '<=', $until)->get()
            ->map(fn (InsurancePolicy $policy): array => $this->item('insurance', $policy->label(), $policy->policy_number ?? '', $policy->ends_on, route('insurance.show', $policy)))
            ->all();
    }

    /**
     * Active subscriptions renewing soon, or past their date without being rolled on.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function subscriptions(CarbonInterface $until): array
    {
        $canEdit = $this->me->can('subscriptions.edit');

        return SoftwareSubscription::active()->whereDate('renews_on', '<=', $until)->get()
            ->map(fn (SoftwareSubscription $subscription): array => $this->item(
                'subscriptions',
                $subscription->name,
                collect([$subscription->vendor, $subscription->auto_renews ? 'Renews by itself' : 'Renew or let go', $subscription->notice_days > 0 ? 'notice by '.$subscription->noticeBy()->format('j M Y') : null])->filter()->implode(' · '),
                $subscription->renews_on,
                $canEdit ? route('subscriptions.edit', $subscription) : route('subscriptions.index'),
            ))
            ->all();
    }

    /**
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function renewals(CarbonInterface $until): array
    {
        return ItRenewal::where('status', 'active')->whereDate('expires_on', '<=', $until)->get()
            ->map(fn (ItRenewal $renewal): array => $this->item('renewals', $renewal->name, collect([$renewal->kindLabel(), $renewal->provider, $renewal->auto_renews ? 'Renews by itself' : null])->filter()->implode(' · '), $renewal->expires_on, route('renewals.show', $renewal)))
            ->all();
    }

    /**
     * Time-limited permission to work, from each person's latest check.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function rightToWork(CarbonInterface $until): array
    {
        return User::with('lastRightToWorkCheck')->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $person): bool => $person->lastRightToWorkCheck?->expires_on !== null && $person->lastRightToWorkCheck->expires_on->lte($until))
            ->map(fn (User $person): array => $this->item('right_to_work', $person->name, 'Permission to work runs out · check again', $person->lastRightToWorkCheck->expires_on, route('right-to-work.show', $person)))
            ->values()->all();
    }

    /**
     * Photocard licences running out, from each person's latest check.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function drivingLicences(CarbonInterface $until): array
    {
        return User::with('lastDrivingLicenceCheck')->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $person): bool => $person->lastDrivingLicenceCheck?->licence_expires_on !== null && $person->lastDrivingLicenceCheck->licence_expires_on->lte($until))
            ->map(fn (User $person): array => $this->item('driving_licences', $person->name, 'Photocard licence', $person->lastDrivingLicenceCheck->licence_expires_on, route('driving-licences.show', $person)))
            ->values()->all();
    }

    /**
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function forkliftLicences(CarbonInterface $until): array
    {
        return ForkliftOperator::with('user')->whereDate('expires_on', '<=', $until)->get()
            ->filter(fn (ForkliftOperator $operator): bool => $operator->user !== null)
            ->map(fn (ForkliftOperator $operator): array => $this->item('forklift_licences', $operator->user->name, 'Operator licence · '.$operator->kindLabels(), $operator->expires_on, route('forklifts.index')))
            ->values()->all();
    }

    /**
     * Each person's latest record of a course that runs out (lapsed training
     * is on the Training gaps report).
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function training(CarbonInterface $until): array
    {
        $records = TrainingController::latestRecords()
            ->filter(fn (TrainingRecord $record): bool => $record->expires_on !== null && $record->expires_on->gte(today()) && $record->expires_on->lte($until));
        $names = User::whereKey($records->pluck('user_id')->unique()->all())->pluck('name', 'id');

        return $records
            ->filter(fn (TrainingRecord $record): bool => $names->has($record->user_id))
            ->map(fn (TrainingRecord $record): array => $this->item('training', $names[$record->user_id], $record->course?->name ?? 'Training', $record->expires_on, route('training.index')))
            ->values()->all();
    }

    /**
     * Each person's (or contractor's) latest induction that runs out soon.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function inductions(CarbonInterface $until): array
    {
        return SiteInduction::with('user')->whereDate('expires_on', '>=', today())->orderByDesc('expires_on')->orderByDesc('id')->get()
            ->unique(fn (SiteInduction $induction): string => $induction->user_id !== null ? 'user:'.$induction->user_id : 'contractor:'.mb_strtolower(trim((string) $induction->contractor_name)).':'.mb_strtolower(trim((string) $induction->company)))
            ->filter(fn (SiteInduction $induction): bool => $induction->expires_on->lte($until))
            ->map(fn (SiteInduction $induction): array => $this->item('inductions', $induction->name(), $induction->isContractor() ? 'Contractor'.($induction->company ? ' · '.$induction->company : '') : 'Staff', $induction->expires_on, route('inductions.index')))
            ->values()->all();
    }

    /**
     * Each vehicle's current permit that runs out soon.
     *
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function parking(CarbonInterface $until): array
    {
        return ParkingPermit::with('holder')->current()->orderByDesc('valid_until')->orderByDesc('id')->get()
            ->unique('registration')
            ->filter(fn (ParkingPermit $permit): bool => $permit->valid_until->lte($until))
            ->map(fn (ParkingPermit $permit): array => $this->item('parking', $permit->registration, $permit->holderLabel().' · '.$permit->carParkLabel(), $permit->valid_until, route('parking.index')))
            ->values()->all();
    }

    /**
     * @return list<array{source: string, name: string, detail: string, date: CarbonInterface, url: string}>
     */
    private function warranties(CarbonInterface $until): array
    {
        return Equipment::where('status', '!=', 'retired')->whereNotNull('warranty_ends_on')
            ->whereDate('warranty_ends_on', '>=', today())->whereDate('warranty_ends_on', '<=', $until)->get()
            ->map(fn (Equipment $equipment): array => $this->item('warranties', $equipment->label(), 'Warranty', $equipment->warranty_ends_on, route('equipment.show', $equipment)))
            ->all();
    }

    /**
     * @return array{source: string, name: string, detail: string, date: CarbonInterface, url: string}
     */
    private function item(string $source, string $name, string $detail, CarbonInterface $date, string $url): array
    {
        return ['source' => $source, 'name' => $name, 'detail' => $detail, 'date' => $date->copy()->startOfDay(), 'url' => $url];
    }
}
