<?php

namespace App\Http\Controllers;

use App\Services\CarbonFootprint;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The carbon report: emissions by scope and source over the last 12
 * months or a calendar year, from the registers that already record the
 * activity behind them.
 */
class CarbonReportController extends Controller
{
    /** How many past calendar years can be chosen. */
    public const YEARS_BACK = 3;

    public function index(Request $request): View
    {
        [$period, $from, $to] = $this->period($request);

        return view('reports.carbon', [
            'period' => $period,
            'periods' => $this->periods(),
            'from' => $from,
            'to' => $to,
            'factorsYear' => config('fortvale.carbon.factors_year'),
            ...(new CarbonFootprint($from, $to))->calculate(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$period, $from, $to] = $this->period($request);
        $figures = (new CarbonFootprint($from, $to))->calculate();

        return response()->streamDownload(function () use ($figures) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Scope', 'Source', 'Amount', 'Unit', 'kg CO2e per unit', 'Tonnes CO2e'], escape: '');
            foreach ($figures['rows'] as $row) {
                fputcsv($out, array_map(Csv::safe(...), [$row['scope'], $row['source'], round($row['amount'], 2), $row['unit'], $row['factor'], round($row['kg'] / 1000, 3)]), escape: '');
            }
            fclose($out);
        }, 'carbon-'.$period.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The chosen period: the last 12 months up to today, or a calendar year.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private function period(Request $request): array
    {
        $year = $request->query('period');
        if (is_string($year) && array_key_exists($year, $this->periods()) && $year !== 'last-12-months') {
            $start = CarbonImmutable::create((int) $year, 1, 1);

            return [$year, $start, $start->endOfYear()->min(CarbonImmutable::today())->startOfDay()];
        }

        $today = CarbonImmutable::today();

        return ['last-12-months', $today->subYear()->addDay(), $today];
    }

    /**
     * @return array<string, string>
     */
    private function periods(): array
    {
        $periods = ['last-12-months' => 'Last 12 months'];
        for ($year = now()->year; $year > now()->year - self::YEARS_BACK; $year--) {
            $periods[(string) $year] = (string) $year.($year === now()->year ? ' so far' : '');
        }

        return $periods;
    }
}
