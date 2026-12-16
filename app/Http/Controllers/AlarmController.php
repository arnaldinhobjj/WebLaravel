<?php

namespace App\Http\Controllers;

use App\Models\AlarmActivation;
use App\Models\Building;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use App\Support\UrgentAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Intruder alarm activations: each time an alarm went off, why, who
 * attended and how quickly, and which buildings are running up false
 * alarms the police count against them.
 */
class AlarmController extends Controller
{
    public function index(Request $request): View
    {
        $buildings = Building::orderBy('name')->get(['id', 'name', 'code']);
        $building = $buildings->firstWhere('id', (int) $request->query('building'));
        $cause = array_key_exists((string) $request->query('cause'), AlarmActivation::CAUSES) ? (string) $request->query('cause') : null;
        $falseCounts = AlarmActivation::countedFalse()->selectRaw('building_id, count(*) as total')->groupBy('building_id')->pluck('total', 'building_id')->map(fn ($total): int => (int) $total);

        return view('alarms.index', [
            'activations' => AlarmActivation::with(['building', 'attendedBy'])
                ->when($building, fn ($query) => $query->where('building_id', $building->id))
                ->when($cause, fn ($query) => $query->where('cause', $cause))
                ->orderByDesc('activated_at')->orderByDesc('id')
                ->paginate(25)->withQueryString(),
            'buildings' => $buildings,
            'building' => $building,
            'cause' => $cause,
            'thisMonth' => AlarmActivation::where('activated_at', '>=', now()->startOfMonth())->count(),
            'unknown' => AlarmActivation::where('cause', 'unknown')->count(),
            'atRisk' => $buildings->filter(fn (Building $choice): bool => ($falseCounts[$choice->id] ?? 0) >= AlarmActivation::FALSE_LIMIT)
                ->map(fn (Building $choice): array => ['building' => $choice, 'count' => $falseCounts[$choice->id]])->values(),
            'me' => CurrentUser::get(),
        ]);
    }

    public function create(): View
    {
        return view('alarms.form', ['activation' => new AlarmActivation(['activated_at' => now()->startOfMinute(), 'cause' => 'unknown']), ...$this->choices()]);
    }

    /**
     * Records an activation. A break-in rings the bell for the people who
     * look after alarms straight away.
     */
    public function store(Request $request, UrgentAlerts $urgent): RedirectResponse
    {
        $me = CurrentUser::get();
        $activation = AlarmActivation::create([...$this->validated($request), 'recorded_by_id' => $me->id]);

        if ($activation->cause === 'intruder') {
            Notification::send(
                User::whoCan('alarms.edit')->reject(fn (User $user): bool => $user->id === $me->id),
                new DueDateReminder("Break-in alarm at {$activation->building->name}", "Went off {$activation->activated_at->format('D j M, H:i')}".($activation->zone ? " in {$activation->zone}" : '').". Recorded by {$me->name}.", route('alarms.edit', $activation, false)),
            );
            $urgent->send('alarm', "Break-in alarm at {$activation->building->name}".($activation->zone ? " ({$activation->zone})" : '').", {$activation->activated_at->format('H:i')}.", route('alarms.edit', $activation, false));
        }

        return redirect()->route('alarms.index')->with('status', "Recorded the alarm at {$activation->building->name}.");
    }

    public function edit(AlarmActivation $alarmActivation): View
    {
        $this->authorizeChange($alarmActivation);

        return view('alarms.form', ['activation' => $alarmActivation, ...$this->choices()]);
    }

    public function update(Request $request, AlarmActivation $alarmActivation): RedirectResponse
    {
        $this->authorizeChange($alarmActivation);
        $alarmActivation->update($this->validated($request));

        return redirect()->route('alarms.index')->with('status', 'Saved.');
    }

    /**
     * Whoever recorded an activation can fill it in later; people who edit
     * alarms can change any.
     */
    private function authorizeChange(AlarmActivation $activation): void
    {
        $me = CurrentUser::get();
        abort_unless($me->hasPermission('alarms.edit') || $activation->recorded_by_id === $me->id, 403);
    }

    /**
     * @return array{buildings: mixed, people: mixed}
     */
    private function choices(): array
    {
        return ['buildings' => Building::orderBy('name')->get(['id', 'name', 'code']), 'people' => User::orderBy('name')->get(['id', 'name'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'activated_at' => ['required', 'date', 'before_or_equal:now'],
            'zone' => ['nullable', 'string', 'max:80'],
            'cause' => ['required', Rule::in(array_keys(AlarmActivation::CAUSES))],
            'attended_by_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'attended_at' => ['nullable', 'date', 'after_or_equal:activated_at', 'before_or_equal:now'],
            'police_called' => ['nullable', 'boolean'],
            'police_reference' => ['nullable', 'string', 'max:40'],
            'reset_at' => ['nullable', 'date', 'after_or_equal:activated_at', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'activated_at.before_or_equal' => 'The alarm can’t have gone off in the future.',
            'attended_at.after_or_equal' => 'Someone can’t have arrived before the alarm went off.',
            'reset_at.after_or_equal' => 'The alarm can’t have been reset before it went off.',
        ]);

        $police = (bool) ($data['police_called'] ?? false);

        return [
            'building_id' => (int) $data['building_id'],
            'activated_at' => $data['activated_at'],
            'zone' => filled($data['zone'] ?? null) ? trim($data['zone']) : null,
            'cause' => $data['cause'],
            'attended_by_id' => $data['attended_by_id'] ?? null,
            'attended_at' => $data['attended_at'] ?? null,
            'police_called' => $police,
            'police_reference' => $police && filled($data['police_reference'] ?? null) ? trim($data['police_reference']) : null,
            'reset_at' => $data['reset_at'] ?? null,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }
}
