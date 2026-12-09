<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FireDrill;
use App\Models\FireExtinguisher;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The fire safety log: weekly alarm tests by call point, fire drills and
 * the extinguisher register.
 */
class FireSafetyController extends Controller
{
    public function index(): View
    {
        $callPoints = FireCallPoint::with(['building', 'lastTest'])->orderBy('code')->get();
        $lastDrill = FireDrill::latest('held_at')->first();
        $extinguishers = FireExtinguisher::with('building')->orderBy('code')->get();

        return view('fire-safety.index', [
            'callPoints' => $callPoints,
            'nextCallPoint' => $callPoints->sortBy(fn (FireCallPoint $point): string => $point->lastTest?->tested_at?->toIso8601String() ?? '')->first(),
            'nextTestDue' => FireAlarmTest::nextDue(),
            'recentTests' => FireAlarmTest::with(['callPoint', 'user'])->latest('tested_at')->limit(15)->get(),
            'drills' => FireDrill::with(['building', 'user'])->latest('held_at')->limit(20)->get(),
            'nextDrillDue' => $lastDrill?->held_at->copy()->startOfDay()->addMonths(FireDrill::EVERY_MONTHS),
            'extinguishers' => $extinguishers,
            'extinguishersDue' => $extinguishers->filter(fn (FireExtinguisher $extinguisher): bool => $extinguisher->serviceState() === 'overdue')->count(),
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function storeTest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fire_call_point_id' => ['required', 'integer', Rule::exists(FireCallPoint::class, 'id')],
            'passed' => ['required', 'boolean'],
            'note' => ['nullable', 'required_if:passed,0', 'string', 'max:200'],
        ], ['note.required_if' => 'Say what went wrong.']);

        $test = FireAlarmTest::create($data + ['tested_at' => now(), 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('fire-safety.index')
            ->with('status', $test->passed ? "Alarm test from {$test->callPoint->code} recorded: passed." : "Alarm test from {$test->callPoint->code} recorded as failed. Get it fixed and test again.");
    }

    public function storeDrill(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'held_at_time' => ['required', 'date_format:H:i'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'seconds' => ['required', 'integer', 'min:0', 'max:59'],
            'people_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['held_on.before_or_equal' => 'Record a drill once it has happened.']);

        $heldAt = CarbonImmutable::parse("{$data['held_on']} {$data['held_at_time']}");
        if ($heldAt->isFuture()) {
            throw ValidationException::withMessages(['held_at_time' => 'Record a drill once it has happened.']);
        }
        $seconds = $data['minutes'] * 60 + $data['seconds'];
        if ($seconds === 0) {
            throw ValidationException::withMessages(['minutes' => 'How long did it take to get everyone out?']);
        }

        $drill = FireDrill::create([
            'held_at' => $heldAt, 'building_id' => $data['building_id'] ?? null, 'evacuation_seconds' => $seconds,
            'people_count' => $data['people_count'] ?? null, 'notes' => $data['notes'] ?? null, 'user_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('fire-safety.index')->with('status', "Drill recorded: everyone out in {$drill->evacuationTime()}."
            .($drill->isSlow() ? ' That is over the '.intdiv(FireDrill::TARGET_SECONDS, 60).' minute target.' : ''));
    }

    public function storeCallPoint(Request $request): RedirectResponse
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique(FireCallPoint::class, 'code')],
            'location' => ['required', 'string', 'max:160'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
        ], ['code.unique' => 'There is already a call point with that number.']);

        $point = FireCallPoint::create($data);

        return redirect()->route('fire-safety.index')->with('status', "Added call point {$point->code}.");
    }

    public function destroyCallPoint(FireCallPoint $callPoint): RedirectResponse
    {
        $callPoint->delete();

        return redirect()->route('fire-safety.index')->with('status', "Removed call point {$callPoint->code} and its tests.");
    }

    public function storeExtinguisher(Request $request): RedirectResponse
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validateWithBag('extinguisher', [
            'code' => ['required', 'string', 'max:20', Rule::unique(FireExtinguisher::class, 'code')],
            'type' => ['required', Rule::in(array_keys(FireExtinguisher::TYPES))],
            'location' => ['required', 'string', 'max:160'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'last_serviced_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['code.unique' => 'There is already an extinguisher with that number.']);

        $extinguisher = FireExtinguisher::create($data);

        return redirect()->route('fire-safety.index')->with('status', "Added extinguisher {$extinguisher->code}.");
    }

    /**
     * Mark an extinguisher as serviced today, or on the day the contractor came.
     */
    public function serviceExtinguisher(Request $request, FireExtinguisher $extinguisher): RedirectResponse
    {
        $data = $request->validate(['serviced_on' => ['nullable', 'date', 'before_or_equal:today']]);

        $extinguisher->update(['last_serviced_on' => $data['serviced_on'] ?? today()]);

        return redirect()->route('fire-safety.index')->with('status', "Extinguisher {$extinguisher->code} is next due a service on {$extinguisher->serviceDueOn()->format('j M Y')}.");
    }

    public function destroyExtinguisher(FireExtinguisher $extinguisher): RedirectResponse
    {
        $extinguisher->delete();

        return redirect()->route('fire-safety.index')->with('status', "Removed extinguisher {$extinguisher->code}.");
    }
}
