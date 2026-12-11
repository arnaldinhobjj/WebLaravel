<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A forklift or other powered truck. The operator checks it before each
 * day's use; one that fails stays off until a check passes.
 */
#[Fillable(['reference', 'kind', 'make_model', 'warehouse_id', 'retired_on'])]
class Forklift extends Model
{
    /** @var array<string, string> */
    public const KINDS = [
        'counterbalance' => 'Counterbalance',
        'reach' => 'Reach truck',
        'pallet_truck' => 'Powered pallet truck',
        'order_picker' => 'Order picker',
        'telehandler' => 'Telehandler',
    ];

    /**
     * The pre-use check. Each must hold for the truck to be used.
     *
     * @var array<string, string>
     */
    public const CHECKS = [
        'forks' => 'Forks and carriage not cracked, bent or worn',
        'mast' => 'Mast, chains and rollers undamaged and lubricated',
        'hydraulics' => 'No hydraulic, fuel or oil leaks',
        'tyres' => 'Tyres and wheels in good condition',
        'brakes' => 'Service and parking brakes work',
        'steering' => 'Steering works smoothly',
        'warnings' => 'Horn, lights, beacon and reversing alarm work',
        'seatbelt' => 'Seat belt and seat secure',
        'power' => 'Battery charged and secure, or fuel and gas secure',
        'controls' => 'All controls work and return to neutral',
    ];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<ForkliftCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(ForkliftCheck::class)->orderByDesc('checked_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<ForkliftCheck, $this>
     */
    public function lastCheck(): HasOne
    {
        return $this->hasOne(ForkliftCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<Forklift>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    /**
     * retired, failed (its last check failed: off until one passes),
     * unchecked (not checked yet today) or ok (checked and fine today).
     */
    public function status(): string
    {
        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastCheck !== null && ! $this->lastCheck->passed => 'failed',
            $this->lastCheck === null || ! $this->lastCheck->checked_on->isToday() => 'unchecked',
            default => 'ok',
        };
    }

    public function label(): string
    {
        return collect([$this->reference, self::KINDS[$this->kind] ?? $this->kind])->implode(' · ');
    }
}
