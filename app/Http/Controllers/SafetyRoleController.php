<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\SafetyRole;
use App\Models\SafetyRoleHolder;
use App\Models\SafetyRoleTarget;
use App\Models\TrainingCourse;
use App\Models\User;
use App\Services\SafetyCover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Safety roles: who the first aiders and fire marshals are in each
 * building, and whether there are enough in-date ones in today.
 */
class SafetyRoleController extends Controller
{
    public function index(): View
    {
        $rows = SafetyCover::rows();

        return view('safety-roles.index', [
            'byBuilding' => $rows->groupBy(fn (array $row): int => $row['building']->id),
            'shortfalls' => $rows->where('short', true)->count(),
            'lapsed' => $rows->sum(fn (array $row): int => $row['holders']->whereIn('qualification', ['expired', 'untrained'])->count()),
            'expiring' => $rows->sum(fn (array $row): int => $row['holders']->where('qualification', 'expiring')->count()),
            'roles' => SafetyRole::with('course')->orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => User::orderBy('name')->get(['id', 'name']),
            'courses' => TrainingCourse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('role', [
            'name' => ['required', 'string', 'max:60', Rule::unique(SafetyRole::class, 'name')],
            'training_course_id' => ['nullable', 'integer', Rule::exists(TrainingCourse::class, 'id')],
        ], ['name.unique' => 'There is already a role with that name.']);

        $role = SafetyRole::create($data);

        return redirect()->route('safety-roles.index')->with('status', "Added the {$role->name} role. Name who holds it in each building.");
    }

    public function storeHolder(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('holder', [
            'safety_role_id' => ['required', 'integer', Rule::exists(SafetyRole::class, 'id')],
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
        ]);

        $holder = SafetyRoleHolder::firstOrCreate($data);

        return redirect()->route('safety-roles.index')->with('status', $holder->wasRecentlyCreated
            ? "{$holder->user->name} is now a {$holder->role->name} for {$holder->building->name}."
            : "{$holder->user->name} already holds that role there.");
    }

    public function destroyHolder(SafetyRoleHolder $holder): RedirectResponse
    {
        $holder->delete();

        return redirect()->route('safety-roles.index')->with('status', "{$holder->user->name} is no longer a {$holder->role->name} for {$holder->building->name}.");
    }

    /**
     * Sets how many holders a building needs; 0 means none needed.
     */
    public function storeTarget(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('target', [
            'safety_role_id' => ['required', 'integer', Rule::exists(SafetyRole::class, 'id')],
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'needed' => ['required', 'integer', 'min:0', 'max:50'],
        ]);

        $key = ['safety_role_id' => $data['safety_role_id'], 'building_id' => $data['building_id']];
        if ((int) $data['needed'] === 0) {
            SafetyRoleTarget::where($key)->delete();
        } else {
            SafetyRoleTarget::updateOrCreate($key, ['needed' => $data['needed']]);
        }
        $role = SafetyRole::findOrFail($data['safety_role_id']);
        $building = Building::findOrFail($data['building_id']);

        return redirect()->route('safety-roles.index')->with('status', (int) $data['needed'] === 0
            ? "{$building->name} no longer needs a {$role->name}."
            : "{$building->name} needs {$data['needed']} × {$role->name}.");
    }
}
