<?php

namespace App\Http\Controllers;

use App\Services\ComplianceReport;
use App\Support\Csv;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports → Compliance: one page with what is out of date or still open,
 * each figure linking to the page that lists it, and the last few months.
 */
class ComplianceReportController extends Controller
{
    public function index(ComplianceReport $report): View
    {
        return view('reports.compliance', ['figures' => $report->figures(), 'trend' => $report->trend()]);
    }

    /**
     * The figures and the monthly trend as a CSV file.
     */
    public function export(ComplianceReport $report): StreamedResponse
    {
        $figures = $report->figures();
        $trend = $report->trend();

        return response()->streamDownload(function () use ($figures, $trend) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Figure', 'Value', 'Needs attention', 'Detail'], escape: '');
            foreach ($figures as $figure) {
                fputcsv($out, array_map(Csv::safe(...), [$figure['label'], $figure['value'] ?? '', $figure['attention'] ? 'yes' : 'no', $figure['detail']]), escape: '');
            }
            fputcsv($out, [], escape: '');
            fputcsv($out, ['Month', ...array_map(fn (Carbon $month): string => $month->format('Y-m'), $trend['months'])], escape: '');
            foreach ($trend['rows'] as $row) {
                fputcsv($out, [$row['label'], ...$row['values']], escape: '');
            }
            fclose($out);
        }, 'compliance-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
