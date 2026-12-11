<?php

namespace App\Services;

use App\Models\Building;
use App\Models\LeaveRequest;
use App\Models\SafetyRole;
use App\Models\SafetyRoleHolder;
use App\Models\SafetyRoleTarget;
use App\Models\TrainingRecord;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Works out, for each building and safety role, how many holders count as
 * cover today: their certificate for the role's course is in date and they
 * aren't on approved leave.
 */
class SafetyCover
{
    /**
     * One row per building and role that has a target or a holder.
     *
     * @return Collection<int, array{building: Building, role: SafetyRole, needed: int, available: int, short: bool, holders: Collection<int, array{holder: SafetyRoleHolder, qualification: string, expires_on: ?CarbonInterface, away: bool}>}>
     */
    public static function rows(): Collection
    {
        $roles = SafetyRole::with('course')->orderBy('name')->get()->keyBy('id');
        if ($roles->isEmpty()) {
            return collect();
        }

        $holders = SafetyRoleHolder::with('user')->get();
        $targets = SafetyRoleTarget::where('needed', '>', 0)->get()->keyBy(fn (SafetyRoleTarget $target): string => $target->building_id.':'.$target->safety_role_id);
        $buildingIds = $holders->pluck('building_id')->merge($targets->pluck('building_id'))->unique();
        $buildings = Building::whereIn('id', $buildingIds)->orderBy('name')->get();

        $courseIds = $roles->pluck('training_course_id')->filter()->unique()->values();
        $latestExpiry = TrainingRecord::whereIn('training_course_id', $courseIds)->whereIn('user_id', $holders->pluck('user_id')->unique())
            ->orderBy('completed_on')->orderBy('id')->get()
            ->keyBy(fn (TrainingRecord $record): string => $record->training_course_id.':'.$record->user_id);
        $away = LeaveRequest::approvedBetween(today(), today())->pluck('user_id')->flip();

        $rows = collect();
        foreach ($buildings as $building) {
            foreach ($roles as $role) {
                $needed = $targets->get($building->id.':'.$role->id)?->needed ?? 0;
                $roleHolders = $holders->where('building_id', $building->id)->where('safety_role_id', $role->id)
                    ->sortBy(fn (SafetyRoleHolder $holder): string => $holder->user->name)
                    ->map(function (SafetyRoleHolder $holder) use ($role, $latestExpiry, $away): array {
                        $record = $role->training_course_id === null ? null : $latestExpiry->get($role->training_course_id.':'.$holder->user_id);

                        return [
                            'holder' => $holder,
                            'qualification' => match (true) {
                                $role->training_course_id === null => 'valid',
                                $record === null => 'untrained',
                                default => $record->state(),
                            },
                            'expires_on' => $record?->expires_on,
                            'away' => $away->has($holder->user_id),
                        ];
                    })->values();
                if ($needed === 0 && $roleHolders->isEmpty()) {
                    continue;
                }

                $available = $roleHolders->filter(fn (array $row): bool => in_array($row['qualification'], ['valid', 'expiring'], true) && ! $row['away'])->count();
                $rows->push(['building' => $building, 'role' => $role, 'needed' => $needed, 'available' => $available, 'short' => $available < $needed, 'holders' => $roleHolders]);
            }
        }

        return $rows;
    }

    /**
     * @return Collection<int, array{building: Building, role: SafetyRole, needed: int, available: int, short: bool, holders: Collection<int, array<string, mixed>>}>
     */
    public static function shortfalls(): Collection
    {
        return self::rows()->where('short', true)->values();
    }
}
