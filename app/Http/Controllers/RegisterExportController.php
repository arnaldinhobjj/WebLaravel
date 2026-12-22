<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\Contract;
use App\Models\Equipment;
use App\Models\FgasUnit;
use App\Models\Gift;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\InterestDeclaration;
use App\Models\SoftwareSubscription;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads of whole registers, for audits, insurers and finance:
 * equipment, suppliers, vehicles, buildings, contracts, insurance, software
 * subscriptions, building certificates, F-gas units, gifts and hospitality,
 * and declarations of interest. Registers of a kind of record that can have
 * custom fields end with a column for each of them.
 */
class RegisterExportController extends Controller
{
    /**
     * Each register, with the permission it needs.
     *
     * @var array<string, string>
     */
    public const REGISTERS = [
        'equipment' => 'equipment.view',
        'suppliers' => 'suppliers.view',
        'vehicles' => 'fleet.view',
        'buildings' => 'buildings.view',
        'contracts' => 'contracts.view',
        'insurance' => 'insurance.view',
        'subscriptions' => 'subscriptions.view',
        'building-certificates' => 'building_certificates.view',
        'fgas' => 'fgas.view',
        'gifts' => 'gifts.manage',
        'interests' => 'interests.manage',
    ];

    public function show(string $register): StreamedResponse
    {
        abort_unless(array_key_exists($register, self::REGISTERS), 404);
        abort_unless(CurrentUser::get()->can(self::REGISTERS[$register]), 403);

        [$headings, $rows] = $this->{str($register)->camel()->toString()}();

        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (mixed $cell): mixed => is_string($cell) && ! Csv::isNumber($cell) ? Csv::safe($cell) : $cell, $row), escape: '');
            }
            fclose($out);
        }, $register.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The columns of the equipment list, with location and warranty date in full.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function equipment(): array
    {
        return $this->withCustomFields('equipment',
            ['Asset tag', 'Name', 'Category', 'Status', 'Building', 'Location', 'With', 'Warranty ends'],
            Equipment::with(['building', 'assignedTo'])->orderBy('asset_tag')->get(),
            fn (Equipment $item): array => [
                $item->asset_tag, $item->name, $item->categoryLabel(), $item->statusLabel(), $item->building?->label() ?? '', $item->location ?? '',
                $item->assignedTo?->name ?? '', $item->warranty_ends_on?->toDateString() ?? '',
            ],
        );
    }

    /**
     * The columns of the suppliers list.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function suppliers(): array
    {
        return $this->withCustomFields('suppliers',
            ['Name', 'Category', 'Status', 'Score (out of 5)', 'Ratings', 'Contact', 'Phone', 'Account'],
            Supplier::withCount('ratings')->withAvg('ratings', 'quality')->withAvg('ratings', 'delivery')->withAvg('ratings', 'price')->orderBy('name')->get(),
            fn (Supplier $supplier): array => [
                $supplier->name, $supplier->categoryLabel(), $supplier->statusLabel(),
                $supplier->ratings_count > 0 ? Supplier::overallScore((float) $supplier->ratings_avg_quality, (float) $supplier->ratings_avg_delivery, (float) $supplier->ratings_avg_price) : '',
                $supplier->ratings_count, $supplier->contact_name ?? '', $supplier->phone ?? '', $supplier->account_number ?? '',
            ],
        );
    }

    /**
     * The columns of the fleet list, and the status that its tabs split on.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function vehicles(): array
    {
        return $this->withCustomFields('vehicles',
            ['Registration', 'Make and model', 'Kind', 'Status', 'Driver', 'MOT due', 'Service due', 'Mileage'],
            Vehicle::with(['driver', 'latestReading'])->orderBy('registration')->get(),
            fn (Vehicle $vehicle): array => [
                $vehicle->registration, $vehicle->make_model, $vehicle->kindLabel(), $vehicle->statusLabel(), $vehicle->driver?->name ?? 'Pool',
                $vehicle->mot_due_on?->toDateString() ?? '', $vehicle->service_due_on?->toDateString() ?? '', $vehicle->latestReading?->odometer ?? '',
            ],
        );
    }

    /**
     * The columns of the buildings list.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function buildings(): array
    {
        return $this->withCustomFields('buildings',
            ['Name', 'Code', 'Address', 'Contact'],
            Building::with('contact')->orderBy('name')->get(),
            fn (Building $building): array => [$building->name, $building->code ?? '', $building->address ?? '', $building->contact?->name ?? ''],
        );
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function contracts(): array
    {
        return $this->withCustomFields('contracts',
            ['Title', 'Supplier', 'Reference', 'Starts', 'Current term ends', 'Notice (days)', 'Notice by', 'Renews by itself', 'Renews for (months)', 'Yearly value', 'Owner', 'State'],
            Contract::with(['supplier', 'owner'])->orderBy('title')->get(),
            fn (Contract $contract): array => [
                $contract->title, $contract->supplier?->name ?? '', $contract->reference ?? '', $contract->starts_on?->toDateString() ?? '',
                $contract->currentEnd()?->toDateString() ?? '', $contract->notice_days, $contract->noticeBy()?->toDateString() ?? '',
                $contract->auto_renews ? 'yes' : 'no', $contract->auto_renews ? $contract->renewal_months : '', $this->money($contract->annual_value_cents),
                $contract->owner?->name ?? '', $contract->stateLabel(),
            ],
        );
    }

    /**
     * A register's own columns followed by one for each custom field of its area.
     *
     * @template TRecord of Model
     *
     * @param  list<string>  $headings
     * @param  Collection<int, TRecord>  $records
     * @param  Closure(TRecord): list<mixed>  $row
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function withCustomFields(string $area, array $headings, Collection $records, Closure $row): array
    {
        $custom = CustomFields::exportColumns($area, $records);

        return [
            [...$headings, ...$custom->exportHeadings()],
            $records->map(fn (Model $record): array => [...$row($record), ...$custom->exportValuesFor($record)]),
        ];
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function insurance(): array
    {
        return [
            ['Kind', 'Insurer', 'Broker', 'Policy number', 'Cover', 'Starts', 'Ends', 'Premium', 'Excess', 'Sum insured', 'Owner', 'Open claims', 'State'],
            InsurancePolicy::with('owner')->withCount(['claims as open_claims_count' => fn ($query) => $query->whereIn('status', InsuranceClaim::OPEN_STATUSES)])
                ->orderBy('ends_on')->get()->map(fn (InsurancePolicy $policy): array => [
                    InsurancePolicy::KINDS[$policy->kind] ?? $policy->kind, $policy->insurer, $policy->broker ?? '', $policy->policy_number, $policy->cover ?? '',
                    $policy->starts_on->toDateString(), $policy->ends_on->toDateString(), $this->money($policy->premium_cents), $this->money($policy->excess_cents),
                    $this->money($policy->sum_insured_cents), $policy->owner?->name ?? '', $policy->open_claims_count,
                    match (true) {
                        $policy->isExpired() => 'Expired', $policy->renewsSoon() => 'Renews soon', default => 'In force'
                    },
                ]),
        ];
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function subscriptions(): array
    {
        return [
            ['Name', 'Vendor', 'Category', 'Billing', 'Cost per bill', 'Yearly cost', 'Seats', 'Seats used', 'Renews', 'Renews by itself', 'Notice by', 'Owner', 'Status'],
            SoftwareSubscription::with('owner')->orderBy('name')->get()->map(fn (SoftwareSubscription $subscription): array => [
                $subscription->name, $subscription->vendor ?? '', SoftwareSubscription::CATEGORIES[$subscription->category] ?? $subscription->category,
                SoftwareSubscription::BILLING[$subscription->billing] ?? $subscription->billing, $this->money($subscription->cost_cents), $this->money($subscription->annualCents()),
                $subscription->seats_total ?? '', $subscription->seats_used ?? '', $subscription->renews_on->toDateString(), $subscription->auto_renews ? 'yes' : 'no',
                $subscription->noticeBy()->toDateString(), $subscription->owner?->name ?? '', $subscription->isActive() ? 'Active' : 'Cancelled',
            ]),
        ];
    }

    /**
     * The certificate in force for each building and kind.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function buildingCertificates(): array
    {
        return [
            ['Building', 'Certificate', 'Reference', 'Issued', 'Expires', 'Issued by', 'Satisfactory', 'Status'],
            BuildingCertificate::current()->sortBy(fn (BuildingCertificate $certificate): string => ($certificate->building?->name ?? '').'|'.$certificate->label())
                ->map(fn (BuildingCertificate $certificate): array => [
                    $certificate->building?->name ?? '', $certificate->label(), $certificate->reference ?? '', $certificate->issued_on->toDateString(),
                    $certificate->expires_on->toDateString(), $certificate->issued_by ?? '', $certificate->satisfactory ? 'yes' : 'no', ucfirst($certificate->status()),
                ]),
        ];
    }

    /**
     * Each unit with its charge, CO2 equivalent, last check and what was topped up in the last 12 months.
     *
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function fgas(): array
    {
        return [
            ['Reference', 'Name', 'Where', 'Refrigerant', 'GWP', 'Charge (kg)', 'Tonnes CO2e', 'Leak detection', 'Check every (months)', 'Last check', 'Next due', 'Status', 'Topped up in 12 months (kg)', 'Retired'],
            FgasUnit::with(['building', 'lastCheck'])->withSum(['checks as added_kg' => fn ($query) => $query->where('checked_on', '>=', today()->subYear()->toDateString())], 'refilled_kg')
                ->orderBy('reference')->get()->map(fn (FgasUnit $unit): array => [
                    $unit->reference, $unit->name, $unit->place(), $unit->refrigerant, $unit->gwp, (float) $unit->charge_kg, $unit->tonnesCo2e(), $unit->has_leak_detection ? 'yes' : 'no',
                    $unit->checkEveryMonths() ?? '', $unit->lastCheck?->checked_on->toDateString() ?? '', $unit->nextDueOn()?->toDateString() ?? '', ucfirst($unit->status()),
                    round((float) $unit->added_kg, 2), $unit->retired_on?->toDateString() ?? '',
                ]),
        ];
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function gifts(): array
    {
        return [
            ['Date', 'Person', 'Offered or given', 'Kind', 'Who from or to', 'Supplier', 'What', 'Value', 'Why', 'Status', 'Decided by', 'Decided on', 'Note', 'Given back on'],
            Gift::with(['user', 'supplier', 'decidedBy'])->orderByDesc('occurred_on')->orderByDesc('id')->get()->map(fn (Gift $gift): array => [
                $gift->occurred_on->toDateString(), $gift->user?->name ?? '', $gift->directionLabel(), $gift->kindLabel(), $gift->counterparty, $gift->supplier?->name ?? '',
                $gift->description, $this->money($gift->value_cents), $gift->reason ?? '', $gift->statusLabel(), $gift->decidedBy?->name ?? '',
                $gift->decided_at?->toDateString() ?? '', $gift->decision_note ?? '', $gift->given_back_on?->toDateString() ?? '',
            ]),
        ];
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function interests(): array
    {
        return [
            ['Person', 'Kind', 'With', 'Supplier', 'Details', 'Started', 'Ended', 'Reviewed by', 'Reviewed on', 'Review note'],
            InterestDeclaration::with(['user', 'supplier', 'reviewedBy'])->orderByDesc('started_on')->orderByDesc('id')->get()->map(fn (InterestDeclaration $declaration): array => [
                $declaration->user?->name ?? '', $declaration->kindLabel(), $declaration->party, $declaration->supplier?->name ?? '', $declaration->details,
                $declaration->started_on?->toDateString() ?? '', $declaration->ended_on?->toDateString() ?? '', $declaration->reviewedBy?->name ?? '',
                $declaration->reviewed_at?->toDateString() ?? '', $declaration->review_note ?? '',
            ]),
        ];
    }

    private function money(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }
}
