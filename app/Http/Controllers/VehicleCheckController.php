<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCheck;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Walkaround checks: a driver ticks through the vehicle before using it.
 * Defects tell the fleet managers, and an unsafe vehicle comes off the road.
 */
class VehicleCheckController extends Controller
{
    public function create(Vehicle $vehicle): View
    {
        return view('fleet.check', ['vehicle' => $vehicle]);
    }

    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_unless($vehicle->status === 'active', 422, 'Only vehicles in use are checked.');
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', Rule::in(['ok', 'defect'])],
            'note' => ['nullable', 'string', 'max:500'],
            'safe_to_drive' => ['required', 'boolean'],
        ]);

        $missing = array_diff(array_keys(VehicleCheck::ITEMS), array_keys($data['items']));
        if ($missing !== []) {
            throw ValidationException::withMessages(['items' => 'Check every item: '.implode(', ', array_map(fn (string $item): string => mb_strtolower(VehicleCheck::ITEMS[$item]), $missing)).'.']);
        }
        $defects = array_values(array_intersect(array_keys(VehicleCheck::ITEMS), array_keys(array_filter($data['items'], fn (string $result): bool => $result === 'defect'))));
        if ($defects !== [] && trim((string) ($data['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Describe the defect.']);
        }
        if ($defects === [] && ! $data['safe_to_drive']) {
            throw ValidationException::withMessages(['safe_to_drive' => 'Mark the item that makes it unsafe as a defect.']);
        }

        $me = CurrentUser::get();
        $check = $vehicle->checks()->create([
            'user_id' => $me->id, 'checked_at' => now(), 'defects' => $defects, 'note' => $data['note'] ?? null, 'safe_to_drive' => (bool) $data['safe_to_drive'],
        ]);

        if (! $check->safe_to_drive) {
            $vehicle->update(['status' => 'off_road']);
        }
        if ($defects !== []) {
            $managers = User::with(['tags', 'department.tags'])->where('id', '!=', $me->id)->get()->filter(fn (User $user): bool => $user->hasPermission('fleet.edit'));
            Notification::send($managers, new DueDateReminder(
                ($check->safe_to_drive ? 'Defect reported on ' : 'Off the road: ')."{$vehicle->registration}",
                implode(', ', $check->defectLabels())." · {$check->note} · {$me->name}",
                route('fleet.show', $vehicle, false).'#checks',
            ));
        }

        return redirect()->route('fleet.show', $vehicle)->with('status', match (true) {
            ! $check->safe_to_drive => "Recorded the check. {$vehicle->registration} is now off the road, and the fleet managers have been told.",
            $defects !== [] => 'Recorded the check. The fleet managers have been told about the defect.',
            default => 'Recorded the check. Safe to drive.',
        });
    }
}
