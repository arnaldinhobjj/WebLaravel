<?php

namespace App\Support;

use App\Models\Defibrillator;
use App\Models\Equipment;
use App\Models\FireDoor;
use App\Models\Forklift;
use App\Models\Ladder;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\PatAppliance;
use App\Models\PressureSystem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Registers whose items can carry a QR label. Scanning one opens a page to
 * see the item or report a fault with it.
 */
class QrLabels
{
    /** Labels on one printable page; longer registers are split into pages. */
    public const PER_PAGE = 240;

    /**
     * @var array<string, array{label: string, model: class-string<Model>, route: string, can: string, code: string, name: string}>
     */
    public const TYPES = [
        'equipment' => ['label' => 'Equipment', 'model' => Equipment::class, 'route' => 'equipment.show', 'can' => 'equipment.view', 'code' => 'asset_tag', 'name' => 'name'],
        'pat' => ['label' => 'Portable appliances (PAT)', 'model' => PatAppliance::class, 'route' => 'pat.show', 'can' => 'pat.view', 'code' => 'asset_code', 'name' => 'description'],
        'defibrillators' => ['label' => 'Defibrillators', 'model' => Defibrillator::class, 'route' => 'defibrillators.show', 'can' => 'defibrillators.view', 'code' => 'reference', 'name' => 'location'],
        'fire-doors' => ['label' => 'Fire doors', 'model' => FireDoor::class, 'route' => 'fire-doors.show', 'can' => 'fire_safety.view', 'code' => 'reference', 'name' => 'location'],
        'ladders' => ['label' => 'Ladders', 'model' => Ladder::class, 'route' => 'ladders.show', 'can' => 'ladders.view', 'code' => 'reference', 'name' => 'location'],
        'lifting' => ['label' => 'Lifting equipment', 'model' => LiftingEquipment::class, 'route' => 'lifting.show', 'can' => 'lifting.view', 'code' => 'reference', 'name' => 'name'],
        'pressure' => ['label' => 'Pressure systems', 'model' => PressureSystem::class, 'route' => 'pressure.show', 'can' => 'pressure.view', 'code' => 'reference', 'name' => 'name'],
        'lev' => ['label' => 'Extraction (LEV)', 'model' => LevSystem::class, 'route' => 'lev.show', 'can' => 'lev.view', 'code' => 'reference', 'name' => 'name'],
        'forklifts' => ['label' => 'Forklifts', 'model' => Forklift::class, 'route' => 'forklifts.show', 'can' => 'forklifts.view', 'code' => 'reference', 'name' => 'make_model'],
        'vehicles' => ['label' => 'Vehicles', 'model' => Vehicle::class, 'route' => 'fleet.show', 'can' => 'fleet.view', 'code' => 'registration', 'name' => 'make_model'],
    ];

    /**
     * The registers someone may print labels for.
     *
     * @return array<string, string> type => label
     */
    public static function typesFor(User $user): array
    {
        return collect(self::TYPES)->filter(fn (array $type): bool => $user->can($type['can']))->map(fn (array $type): string => $type['label'])->all();
    }

    /**
     * Items still in use, by code, a printable page at a time.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public static function itemsOf(string $type): LengthAwarePaginator
    {
        $config = self::TYPES[$type];
        $model = new $config['model'];
        $query = $model->newQuery()->orderBy($config['code']);
        foreach (['retired_on', 'retired_at'] as $column) {
            if (Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), $column)) {
                $query->whereNull($column);
            }
        }

        return $query->orderBy($model->getKeyName())->paginate(self::PER_PAGE)->withQueryString();
    }

    public static function find(string $type, int $id): ?Model
    {
        return isset(self::TYPES[$type]) ? self::TYPES[$type]['model']::find($id) : null;
    }

    /**
     * "FD-012 · Stairwell B", as printed on the label.
     */
    public static function describe(string $type, Model $item): string
    {
        $config = self::TYPES[$type];

        return collect([$item->getAttribute($config['code']), $item->getAttribute($config['name'])])->filter()->join(' · ');
    }

    /**
     * Where the label's QR code points.
     */
    public static function scanUrl(string $type, Model $item): string
    {
        return AppUrl::route('qr.scan', ['type' => $type, 'id' => $item->getKey()]);
    }
}
