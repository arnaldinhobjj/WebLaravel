<?php

namespace App\Http\Controllers;

use App\Models\ReportSubscription;
use App\Services\ScheduledReports;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reports → Emailed reports: which reports I get as a PDF, and how often.
 */
class ScheduledReportController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();

        return view('reports.scheduled', [
            'reports' => ScheduledReports::for($me),
            'chosen' => ReportSubscription::where('user_id', $me->id)->pluck('frequency', 'report'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $reports = ScheduledReports::for($me);
        $rules = [];
        foreach ($reports as $key => $report) {
            $rules["reports.{$key}"] = ['nullable', Rule::in($report['frequencies'])];
        }
        $chosen = $request->validate($rules)['reports'] ?? [];

        foreach (array_keys($reports) as $key) {
            if (filled($chosen[$key] ?? null)) {
                ReportSubscription::updateOrCreate(['user_id' => $me->id, 'report' => $key], ['frequency' => $chosen[$key]]);
            } else {
                ReportSubscription::where('user_id', $me->id)->where('report', $key)->delete();
            }
        }

        return back()->with('status', 'Saved. Reports are emailed early in the morning.');
    }

    /**
     * The PDF as it would be emailed today, to check before choosing it.
     */
    public function preview(string $report, ScheduledReports $reports): Response
    {
        $me = CurrentUser::get();
        abort_unless(array_key_exists($report, ScheduledReports::for($me)), 404);
        $pdf = $reports->build($me, $report);

        return response($pdf['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf['name'].'"',
        ]);
    }
}
