<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Equipment;
use App\Models\MaintenanceTask;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The maintenance schedule: recurring tasks in order of when they are due,
 * marking them done, and planning them.
 */
class MaintenanceController extends Controller
{
    public const PER_PAGE = 50;

    public const TABS = ['due' => 'Due soon', 'all' => 'All tasks'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), self::TABS) ? $chosen : 'due';
        $mine = $request->boolean('mine');
        $term = trim((string) $request->string('q'));

        $filtered = fn (): Builder => MaintenanceTask::query()
            ->when($mine, fn (Builder $query) => $query->where('assignee_id', $me->id))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])->orWhereRaw('lower(asset) like ? escape \'!\'', [$like]));
            });
        $dueSoon = fn (Builder $query): Builder => $query->where('next_due_on', '<=', today()->addDays(MaintenanceTask::DUE_SOON_DAYS));

        return view('maintenance.index', [
            'me' => $me,
            'tasks' => ($tab === 'due' ? $dueSoon($filtered()) : $filtered())->with('assignee')->orderBy('next_due_on')->orderBy('name')->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => ['due' => $dueSoon($filtered())->count(), 'all' => $filtered()->count()],
            'overdue' => $filtered()->where('next_due_on', '<', today())->count(),
            'tab' => $tab,
            'mine' => $mine,
            'term' => $term,
        ]);
    }

    public function create(Request $request): View
    {
        return view('maintenance.form', ['task' => new MaintenanceTask(['every_days' => 30, 'next_due_on' => today(), ...$this->fromEquipment($request)]), 'people' => $this->people(), 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']), 'equipment' => $this->equipmentChoices()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $task = MaintenanceTask::create($request->validate($this->rules()));

        return redirect()->route('maintenance.show', $task)->with('status', "Added {$task->name} to the schedule.");
    }

    public function show(MaintenanceTask $task): View
    {
        $me = CurrentUser::get();

        return view('maintenance.show', [
            'task' => $task->load(['assignee', 'building', 'equipment', 'logs.user']),
            'canMarkDone' => $task->canBeDoneBy($me),
        ]);
    }

    public function edit(MaintenanceTask $task): View
    {
        return view('maintenance.form', ['task' => $task, 'people' => $this->people(), 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']), 'equipment' => $this->equipmentChoices($task->equipment_id)]);
    }

    public function update(Request $request, MaintenanceTask $task): RedirectResponse
    {
        $task->update($request->validate($this->rules()));

        return redirect()->route('maintenance.show', $task)->with('status', 'Saved.');
    }

    public function destroy(MaintenanceTask $task): RedirectResponse
    {
        $task->delete();

        return redirect()->route('maintenance.index')->with('status', "Removed {$task->name} and its log.");
    }

    /**
     * Logs the task as done and moves its next due date on.
     */
    public function markDone(Request $request, MaintenanceTask $task): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($task->canBeDoneBy($me), 403);

        $data = $request->validate([
            'done_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $task->markDone(Carbon::createFromFormat('!Y-m-d', $data['done_on']), $me, $data['note'] ?? null);

        return back()->with('status', "Logged {$task->name}. Next due ".$task->fresh()->next_due_on->format('j M Y').'.');
    }

    /**
     * @return array<string, list<mixed>>
     */
    /**
     * A new task for a piece of equipment starts with its name, building and place.
     *
     * @return array<string, mixed>
     */
    private function fromEquipment(Request $request): array
    {
        if (! ctype_digit($id = (string) $request->string('equipment')) || ($equipment = Equipment::find((int) $id)) === null) {
            return [];
        }

        return ['equipment_id' => $equipment->id, 'name' => "Service {$equipment->name}", 'building_id' => $equipment->building_id, 'asset' => str($equipment->label())->limit(117)->value()];
    }

    /**
     * Equipment a task can be about: everything not retired, plus its own.
     *
     * @return Collection<int, Equipment>
     */
    private function equipmentChoices(?int $current = null): Collection
    {
        return Equipment::where('status', '!=', 'retired')->orWhere('id', $current)->orderBy('asset_tag')->get(['id', 'asset_tag', 'name']);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'asset' => ['nullable', 'string', 'max:120'],
            'every_days' => ['required', 'integer', 'min:1', 'max:1825'],
            'next_due_on' => ['required', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'equipment_id' => ['nullable', 'integer', Rule::exists(Equipment::class, 'id')],
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
