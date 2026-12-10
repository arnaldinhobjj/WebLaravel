<?php

namespace App\Http\Controllers;

use App\Services\SafetyWeek;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The weekly safety summary: one week of incidents, first aid, fire alarm
 * tests, roll calls, permits, toolbox talks and corrective actions, from
 * the registers the person may see.
 */
class SafetyWeekReportController extends Controller
{
    public function index(Request $request): View
    {
        $day = CarbonImmutable::today();
        $asked = (string) $request->query('week', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) === 1 && checkdate((int) substr($asked, 5, 2), (int) substr($asked, 8, 2), (int) substr($asked, 0, 4))) {
            $day = min(CarbonImmutable::parse($asked), $day);
        }
        $week = new SafetyWeek(CurrentUser::get(), $day);

        return view('reports.safety-week', [
            'week' => $week,
            'sections' => $week->sections(),
            'previous' => $week->start->subWeek()->toDateString(),
            'next' => $week->end->lt(today()) ? $week->start->addWeek()->toDateString() : null,
        ]);
    }
}
