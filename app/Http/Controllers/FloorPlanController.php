<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\FloorPlan;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Services\Files\FileStore;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Floor plans: book a desk or find a room from a map of the floor. People
 * who manage desks upload the picture and pin desks and rooms on it.
 */
class FloorPlanController extends Controller
{
    public function index(): View
    {
        return view('floor-plans.index', [
            'plans' => FloorPlan::with('building')->withCount(['desks', 'rooms'])->orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, FileStore $files): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'image' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp'],
        ]);
        $files->assertAcceptableFor($request->file('image'), 'image');

        $plan = FloorPlan::create(['name' => $data['name'], 'building_id' => $data['building_id'] ?? null]);
        $files->attach(CurrentUser::get(), 'floor_plan', (string) $plan->id, $request->file('image'));

        return redirect()->route('floor-plans.show', ['floorPlan' => $plan, 'edit' => 1])->with('status', 'Floor plan added. Pick a desk or room, then click where it is on the plan.');
    }

    public function show(Request $request, FloorPlan $floorPlan): View
    {
        $me = CurrentUser::get();
        $day = $this->day((string) $request->string('date'));
        $editing = $request->boolean('edit') && $me->can('desks.edit');
        $desks = $floorPlan->desks()->orderBy('code')->get();
        $rooms = $floorPlan->rooms()->orderBy('name')->get();

        return view('floor-plans.show', [
            'plan' => $floorPlan,
            'image' => $floorPlan->image(),
            'day' => $day,
            'days' => collect(range(0, Desk::BOOK_AHEAD_DAYS))->map(fn (int $offset): Carbon => today()->addDays($offset))->reject->isWeekend()->values(),
            'desks' => $desks,
            'rooms' => $rooms,
            'deskBookings' => DeskBooking::with('user')->whereIn('desk_id', $desks->modelKeys())->whereDate('booked_on', $day)->get()->keyBy('desk_id'),
            'roomBookings' => RoomBooking::whereIn('room_id', $rooms->modelKeys())->whereDate('starts_at', $day)->orderBy('starts_at')->get()->groupBy('room_id'),
            'editing' => $editing,
            'unplacedDesks' => $editing ? Desk::orderBy('code')->get(['id', 'code', 'floor_plan_id']) : collect(),
            'unplacedRooms' => $editing ? Room::orderBy('name')->get(['id', 'name', 'floor_plan_id']) : collect(),
            'me' => $me,
        ]);
    }

    /**
     * Pins a desk or room at a spot on the plan, given as a percentage across
     * and down, or takes it off the plan.
     */
    public function place(Request $request, FloorPlan $floorPlan): RedirectResponse
    {
        $data = $request->validate([
            'place' => ['required', 'string', 'regex:/^(desk|room)-\d+$/'],
            'x' => ['nullable', 'required_unless:remove,1', 'numeric', 'between:0,100'],
            'y' => ['nullable', 'required_unless:remove,1', 'numeric', 'between:0,100'],
            'remove' => ['boolean'],
        ]);
        [$kind, $id] = explode('-', $data['place']);
        $item = $kind === 'desk' ? Desk::findOrFail((int) $id) : Room::findOrFail((int) $id);

        if ($request->boolean('remove')) {
            if ((int) $item->floor_plan_id === $floorPlan->id) {
                $item->forceFill(['floor_plan_id' => null, 'map_x' => null, 'map_y' => null])->save();
            }

            return back()->with('status', 'Taken off the plan.');
        }

        $item->forceFill(['floor_plan_id' => $floorPlan->id, 'map_x' => round((float) $data['x'], 2), 'map_y' => round((float) $data['y'], 2)])->save();

        return redirect()->route('floor-plans.show', ['floorPlan' => $floorPlan, 'edit' => 1])->with('status', ($kind === 'desk' ? "Desk {$item->code}" : $item->name).' pinned on the plan.');
    }

    public function destroy(FloorPlan $floorPlan): RedirectResponse
    {
        $floorPlan->delete();

        return redirect()->route('floor-plans.index')->with('status', "Removed {$floorPlan->name}. Its desks and rooms are still there to book from the lists.");
    }

    private function day(string $asked): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) !== 1 || ! checkdate((int) substr($asked, 5, 2), (int) substr($asked, 8, 2), (int) substr($asked, 0, 4))) {
            return today();
        }
        $day = Carbon::parse($asked)->startOfDay();

        return $day->lt(today()) || $day->gt(today()->addDays(Desk::BOOK_AHEAD_DAYS)) ? today() : $day;
    }
}
