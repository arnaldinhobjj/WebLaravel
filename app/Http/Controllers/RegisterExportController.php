<?php

namespace App\Http\Controllers;

use App\Models\BuildingCertificate;
use App\Models\Contract;
use App\Models\FgasUnit;
use App\Models\Gift;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\InterestDeclaration;
use App\Models\SoftwareSubscription;
use App\Support\Csv;
use App\Support\CurrentUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads of whole registers, for audits, insurers and finance:
 * contracts, insurance, software subscriptions, building certificates,
 * F-gas units, gifts and hospitality, and declarations of interest.
 */
class RegisterExportController extends Controller
{
    /**
     * Each register, with the permission it needs.
     *
     * @var array<string, string>
     */
    public const REGISTERS = [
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
                fputcsv($out, array_map(fn (mixed $cell): mixed => is_string($cell) ? Csv::safe($cell) : $cell, $row), escape: '');
            }
            fclose($out);
        }, $register.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: list<string>, 1: iterable<list<mixed>>}
     */
    private function contracts(): array
    {
        return [
            ['Title', 'Supplier', 'Reference', 'Starts', 'Current term ends', 'Notice (days)', 'Notice by', 'Renews by itself', 'Renews for (months)', 'Yearly value', 'Owner', 'State'],
            Contract::with(['supplier', 'owner'])->orderBy('title')->get()->map(fn (Contract $contract): array => [
                $contract->title, $contract->supplier?->name ?? '', $contract->reference ?? '', $contract->starts_on?->toDateString() ?? '',
                $contract->currentEnd()?->toDateString() ?? '', $contract->notice_days, $contract->noticeBy()?->toDateString() ?? '',
                $contract->auto_renews ? 'yes' : 'no', $contract->auto_renews ? $contract->renewal_months : '', $this->money($contract->annual_value_cents),
                $contract->owner?->name ?? '', $contract->stateLabel(),
            ]),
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
