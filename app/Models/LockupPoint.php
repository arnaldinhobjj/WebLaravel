<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing to check when locking up: for every building, or just one.
 */
#[Fillable(['building_id', 'name', 'position'])]
class LockupPoint extends Model
{
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'position' => 'integer'];
    }

    /**
     * What to check at the building: the points for every building first,
     * then its own, each in their order.
     *
     * @return Collection<int, LockupPoint>
     */
    public static function forBuilding(Building $building): Collection
    {
        return static::query()
            ->where(fn ($query) => $query->whereNull('building_id')->orWhere('building_id', $building->id))
            ->orderBy('position')->orderBy('id')->get()
            ->sortBy(fn (LockupPoint $point): int => $point->building_id === null ? 0 : 1)
            ->values();
    }

    /**
     * Replaces the checklist for one building (or every building, when null)
     * with the names in order.
     *
     * @param  list<string>  $names
     */
    public static function replaceFor(?int $buildingId, array $names): void
    {
        static::query()->where('building_id', $buildingId)->delete();
        foreach (array_values($names) as $position => $name) {
            static::create(['building_id' => $buildingId, 'name' => $name, 'position' => $position]);
        }
    }
}
