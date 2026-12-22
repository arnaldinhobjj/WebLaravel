<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Inspection;
use App\Models\InspectionSchedule;
use App\Models\InspectionTemplate;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The inspection schedule: what is due when and who does it, as a list
 * (overdue first) and a month calendar. Starting one from here links it to
 * the schedule, and finishing it moves the due date on.
 */
class InspectionScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? Carbon::createFromFormat('!Y-m', $request->query('month')) : today()->startOfMonth();
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->startOfDay();
        $schedules = InspectionSchedule::with(['template', 'building', 'assignee'])->orderBy('next_due_on')->get();
        $open = Inspection::whereNull('completed_at')->whereNotNull('inspection_schedule_id')->get(['id', 'inspection_schedule_id', 'due_on'])->keyBy('inspection_schedule_id');

        $calendar = [];
        foreach ($schedules as $schedule) {
            foreach ($schedule->dueDatesBetween($from, $to) as $date) {
                $calendar[$date->toDateString()][] = $schedule;
            }
            // Overdue ones show on today, while today is in the month shown.
            if ($schedule->state() === 'overdue' && today()->between($from, $to)) {
                $calendar[today()->toDateString()][] = $schedule;
            }
        }

        return view('inspections.schedule', [
            'schedules' => $schedules,
            'open' => $open,
            'month' => $month,
            'weeks' => collect(Carbon::parse($from)->startOfWeek()->daysUntil($to->copy()->endOfWeek())->toArray())->map(fn ($day): Carbon => Carbon::instance($day))->chunk(7),
            'calendar' => $calendar,
            'templates' => InspectionTemplate::orderBy('name')->get(['id', 'name']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => User::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schedule = InspectionSchedule::create($this->validated($request));

        return redirect()->route('inspections.schedule')->with('status', "Scheduled {$schedule->template->name}: {$schedule->frequencyLabel()}, next due {$schedule->next_due_on->format('j M Y')}.");
    }

    public function edit(InspectionSchedule $schedule): View
    {
        return view('inspections.schedule-edit', [
            'schedule' => $schedule->load('template'),
            'templates' => InspectionTemplate::orderBy('name')->get(['id', 'name']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => User::active()->orWhere('id', $schedule->assignee_id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Changes a schedule. The next due date stays as it was unless it's
     * changed here, so a new frequency carries on from it rather than
     * starting again from today.
     */
    public function update(Request $request, InspectionSchedule $schedule): RedirectResponse
    {
        $schedule->update($this->validated($request, $schedule));

        return redirect()->route('inspections.schedule')->with('status', "Saved {$schedule->template->name}: {$schedule->frequencyLabel()}, next due {$schedule->next_due_on->format('j M Y')}.");
    }

    public function destroy(InspectionSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return redirect()->route('inspections.schedule')->with('status', 'Schedule removed. Its past inspections are kept.');
    }

    /**
     * Starts the due inspection, or opens the one already started.
     */
    public function start(InspectionSchedule $schedule): RedirectResponse
    {
        $inspection = DB::connection($schedule->getConnectionName())->transaction(function () use ($schedule): Inspection {
            InspectionSchedule::whereKey($schedule->id)->lockForUpdate()->first();

            return Inspection::whereNull('completed_at')->where('inspection_schedule_id', $schedule->id)->first()
                ?? Inspection::start($schedule->template, CurrentUser::get(), [
                    'building_id' => $schedule->building_id, 'location' => $schedule->location,
                    'inspection_schedule_id' => $schedule->id, 'due_on' => $schedule->next_due_on,
                ]);
        });

        return redirect()->route('inspections.show', $inspection);
    }

    /**
     * The fields of the schedule form. A next due date left as the form showed
     * it isn't written back, so it can be long overdue, and saving a form opened
     * before an inspection was finished doesn't undo the move to the next date.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?InspectionSchedule $schedule = null): array
    {
        $dueDateUnchanged = $schedule !== null && $request->input('next_due_on') === $request->input('shown_due_on', $schedule->next_due_on->toDateString());

        $data = $request->validate([
            'inspection_template_id' => ['required', 'integer', Rule::exists(InspectionTemplate::class, 'id')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:160'],
            'assignee_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'interval' => ['required', 'integer', 'min:1', 'max:365'],
            'unit' => ['required', Rule::in(array_keys(InspectionSchedule::UNITS))],
            'next_due_on' => $dueDateUnchanged
                ? ['required', 'date_format:Y-m-d']
                : ['required', 'date_format:Y-m-d', 'after:'.today()->subYear()->toDateString(), 'before:'.today()->addYears(5)->toDateString()],
        ], [], ['inspection_template_id' => 'checklist', 'next_due_on' => 'next due date']);

        return $dueDateUnchanged ? Arr::except($data, 'next_due_on') : $data;
    }
}
