<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\CardTransaction;
use App\Models\Department;
use App\Models\ExpenseClaim;
use App\Models\PurchaseOrder;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Each department's budget against what its people's purchase orders have
 * used month by month (approved or received, in the month they were
 * approved), the budget phased evenly over the year, and where the year is
 * heading at the rate so far. Approved expenses and card spending are shown
 * alongside but don't count against the budget.
 */
class BudgetReportController extends Controller
{
    /** No forecast until this share of the year has gone. */
    public const FORECAST_FROM = 1 / 12;

    public function index(Request $request): View
    {
        $year = $this->year($request);

        return view('reports.budget', [
            'year' => $year,
            'years' => range((int) today()->format('Y'), (int) today()->format('Y') - 3),
            ...$this->report($year),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $report = $this->report($year);
        $months = array_map(fn (int $month): string => Carbon::create($year, $month)->format('M'), range(1, 12));

        return response()->streamDownload(function () use ($report, $months) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Department', 'Budget', ...$months, 'Used', 'Budget to date', 'Under (over) to date', 'Forecast', 'Expenses and cards'], escape: '');
            $amount = fn (?int $cents): ?string => $cents === null ? null : number_format($cents / 100, 2, '.', '');
            foreach ($report['rows'] as $row) {
                // Only the name is anyone's text; amounts stay numbers so negatives still add up.
                fputcsv($out, [
                    Csv::safe($row['label']), $amount($row['budget']), ...array_map($amount, $row['months']),
                    $amount($row['used']), $amount($row['budget_to_date']), $amount($row['variance']), $amount($row['forecast']), $amount($row['other']),
                ], escape: '');
            }
            fclose($out);
        }, "budget-vs-actual-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * One row per department with a budget or spending in the year, plus
     * one for people without a department when they spent anything.
     *
     * @return array{rows: Collection<int, array{label: string, budget: ?int, months: array<int, int>, used: int, budget_to_date: ?int, variance: ?int, forecast: ?int, other: int, state: string}>, totals: array{budget: int, used: int, budget_to_date: int, forecast: ?int, other: int, months: array<int, int>}, elapsed: float, lastMonth: int}
     */
    private function report(int $year): array
    {
        $start = Carbon::create($year);
        $end = $start->copy()->endOfYear();
        $now = (int) today()->format('Y');
        $elapsed = match (true) {
            $year < $now => 1.0,
            $year > $now => 0.0,
            default => today()->dayOfYear / $start->daysInYear,
        };
        $lastMonth = match (true) {
            $year < $now => 12,
            $year > $now => 0,
            default => (int) today()->format('n'),
        };

        $orders = PurchaseOrder::with('requester:id,department_id')->whereIn('status', ['approved', 'received'])->whereBetween('decided_at', [$start, $end])->get();
        $claims = ExpenseClaim::with('user:id,department_id')->where('status', 'approved')->whereDate('spent_on', '>=', $start)->whereDate('spent_on', '<=', $end)->get();
        $cardLines = CardTransaction::with('card.holder:id,department_id')->where('status', 'approved')->whereDate('spent_on', '>=', $start)->whereDate('spent_on', '<=', $end)->get();
        $budgets = Budget::where('year', $year)->pluck('amount_cents', 'department_id');

        $usedBy = $orders->groupBy(fn (PurchaseOrder $order): string => (string) $order->requester?->department_id);
        $otherBy = $claims->map(fn (ExpenseClaim $claim): array => [(string) $claim->user?->department_id, $claim->amount_cents])
            ->concat($cardLines->map(fn (CardTransaction $line): array => [(string) $line->card?->holder?->department_id, $line->amount_cents]))
            ->groupBy(0)->map(fn (Collection $amounts): int => (int) $amounts->sum(1));

        $row = function (string $key, string $label) use ($budgets, $usedBy, $otherBy, $elapsed, $year, $now): array {
            $budget = $key === '' ? null : $budgets->get((int) $key);
            $months = array_fill(1, 12, 0);
            foreach ($usedBy->get($key, collect()) as $order) {
                $months[(int) $order->decided_at->format('n')] += $order->total_cents;
            }
            $used = array_sum($months);
            $budgetToDate = $budget === null ? null : (int) round($budget * $elapsed);
            $forecast = $elapsed >= self::FORECAST_FROM ? (int) round($used / $elapsed) : null;

            return [
                'label' => $label,
                'budget' => $budget,
                'months' => $months,
                'used' => $used,
                'budget_to_date' => $budgetToDate,
                'variance' => $budgetToDate === null ? null : $budgetToDate - $used,
                'forecast' => $forecast,
                'other' => (int) $otherBy->get($key, 0),
                'state' => match (true) {
                    $budget === null => 'none',
                    $used > $budget => 'over',
                    $year === $now && $forecast !== null && $forecast > $budget => 'heading-over',
                    default => 'on-track',
                },
            ];
        };

        $rows = Department::orderBy('name')->get()
            ->map(fn (Department $department): array => $row((string) $department->id, $department->name))
            ->filter(fn (array $row): bool => $row['budget'] !== null || $row['used'] > 0 || $row['other'] > 0)
            ->values();
        $unassigned = $row('', 'No department');
        if ($unassigned['used'] > 0 || $unassigned['other'] > 0) {
            $rows->push($unassigned);
        }

        $usedTotal = (int) $rows->sum('used');

        return [
            'rows' => $rows,
            'totals' => [
                'budget' => (int) $rows->sum('budget'),
                'used' => $usedTotal,
                'budget_to_date' => (int) $rows->sum('budget_to_date'),
                'forecast' => $elapsed >= self::FORECAST_FROM ? (int) round($usedTotal / $elapsed) : null,
                'other' => (int) $rows->sum('other'),
                'months' => array_map(fn (int $month): int => (int) $rows->sum(fn (array $row): int => $row['months'][$month]), array_combine(range(1, 12), range(1, 12))),
            ],
            'elapsed' => $elapsed,
            'lastMonth' => $lastMonth,
        ];
    }

    private function year(Request $request): int
    {
        $year = (int) $request->input('year', today()->format('Y'));
        $now = (int) today()->format('Y');

        return $year >= $now - 3 && $year <= $now ? $year : $now;
    }
}
