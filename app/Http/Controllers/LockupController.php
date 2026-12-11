<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\LockupCheck;
use App\Models\LockupPoint;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Lock-up checks: what to check when each building is locked up at night,
 * recording each lock-up, and telling security when something wasn't secure.
 */
class LockupController extends Controller
{
    /** Lock-ups listed on the page. */
    public const RECENT = 30;

    /** The most points one checklist can have. */
    public const MAX_POINTS = 40;

    public function index(): View
    {
        return view('lock-up.index', [
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
            'latest' => LockupCheck::with('checkedBy')->whereIn('id', LockupCheck::selectRaw('max(id)')->groupBy('building_id'))->get()->keyBy('building_id'),
            'recent' => LockupCheck::with(['building', 'checkedBy'])->orderByDesc('checked_at')->orderByDesc('id')->limit(self::RECENT)->get(),
            'hasChecklist' => LockupPoint::query()->exists(),
        ]);
    }

    public function checklist(): View
    {
        $points = LockupPoint::orderBy('position')->orderBy('id')->get()->groupBy(fn (LockupPoint $point): string => (string) ($point->building_id ?? 'all'));

        return view('lock-up.checklist', [
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
            'points' => $points->map(fn ($group): string => $group->pluck('name')->implode("\n")),
        ]);
    }

    /**
     * Saves the checklist for every building and for each one: one point a line.
     */
    public function saveChecklist(Request $request): RedirectResponse
    {
        $request->validate(['points' => ['array'], 'points.*' => ['nullable', 'string', 'max:6000']]);
        $buildingIds = Building::pluck('id')->map(fn ($id): string => (string) $id)->all();

        $lists = [];
        foreach (['all', ...$buildingIds] as $key) {
            $names = collect(preg_split('/\R/', (string) $request->input("points.{$key}", '')))->map(fn (string $line): string => trim($line))->filter()->unique()->values();
            if ($names->count() > self::MAX_POINTS) {
                throw ValidationException::withMessages(["points.{$key}" => 'A checklist can have at most '.self::MAX_POINTS.' points.']);
            }
            if ($long = $names->first(fn (string $name): bool => mb_strlen($name) > 120)) {
                throw ValidationException::withMessages(["points.{$key}" => 'Keep each point under 120 characters: '.Str::limit($long, 40)]);
            }
            $lists[$key] = $names->all();
        }

        foreach ($lists as $key => $names) {
            LockupPoint::replaceFor($key === 'all' ? null : (int) $key, $names);
        }

        return redirect()->route('lock-up.index')->with('status', 'Saved the lock-up checklist.');
    }

    public function create(Building $building): View
    {
        return view('lock-up.form', ['building' => $building, 'points' => LockupPoint::forBuilding($building)]);
    }

    /**
     * Records a lock-up. Points left unticked weren't secure; they and an
     * alarm that wasn't set are counted as problems and sent to the people
     * who look after lock-ups.
     */
    public function store(Request $request, Building $building): RedirectResponse
    {
        $data = $request->validate([
            'secure' => ['array'],
            'secure.*' => ['boolean'],
            'note' => ['array'],
            'note.*' => ['nullable', 'string', 'max:300'],
            'alarm_set' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $me = CurrentUser::get();

        $items = LockupPoint::forBuilding($building)->map(fn (LockupPoint $point): array => [
            'point' => $point->name,
            'is_secure' => (bool) ($data['secure'][$point->id] ?? false),
            'note' => filled($data['note'][$point->id] ?? null) ? trim($data['note'][$point->id]) : null,
        ]);
        $alarmSet = (bool) ($data['alarm_set'] ?? false);
        $notSecure = $items->where('is_secure', false);

        $check = LockupCheck::create([
            'building_id' => $building->id,
            'checked_by_id' => $me->id,
            'checked_at' => now(),
            'alarm_set' => $alarmSet,
            'problems' => $notSecure->count() + ($alarmSet ? 0 : 1),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ]);
        $check->items()->createMany($items->all());

        if ($check->problems > 0) {
            $found = $notSecure->pluck('point')->when(! $alarmSet, fn ($list) => $list->push('alarm not set'));
            Notification::send(
                User::whoCan('lockups.edit')->reject(fn (User $user): bool => $user->id === $me->id),
                new DueDateReminder("Lock-up problem at {$building->name}", Str::ucfirst(Str::limit($found->implode(', '), 150)).". Checked by {$me->name}.", route('lock-up.show', $check, false)),
            );

            return redirect()->route('lock-up.show', $check)->with('status', "Recorded the lock-up with {$check->problems} ".Str::plural('problem', $check->problems).'. Security has been told.');
        }

        return redirect()->route('lock-up.index')->with('status', "Recorded the lock-up of {$building->name}: all secure.");
    }

    public function show(LockupCheck $lockupCheck): View
    {
        return view('lock-up.show', ['check' => $lockupCheck->load(['building', 'checkedBy', 'items'])]);
    }
}
