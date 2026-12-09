<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A fridge or freezer whose temperature is checked every day.
 */
#[Fillable(['name', 'kind', 'building_id', 'location', 'min_c', 'max_c', 'retired_at'])]
class Fridge extends Model
{
    /**
     * Each kind with its usual safe range in °C.
     *
     * @var array<string, array{label: string, min: float, max: float}>
     */
    public const KINDS = [
        'fridge' => ['label' => 'Fridge', 'min' => 0.0, 'max' => 5.0],
        'freezer' => ['label' => 'Freezer', 'min' => -25.0, 'max' => -18.0],
        'medical' => ['label' => 'Medicine fridge', 'min' => 2.0, 'max' => 8.0],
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
        return ['building_id' => 'integer', 'min_c' => 'float', 'max_c' => 'float', 'retired_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<FridgeReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(FridgeReading::class)->orderByDesc('taken_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<FridgeReading, $this>
     */
    public function lastReading(): HasOne
    {
        return $this->hasOne(FridgeReading::class)->ofMany(['taken_at' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<Fridge>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_at');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind]['label'] ?? ucfirst($this->kind);
    }

    public function range(): string
    {
        return self::celsius($this->min_c).' to '.self::celsius($this->max_c);
    }

    public function isInRange(float $temperature): bool
    {
        return $temperature >= $this->min_c && $temperature <= $this->max_c;
    }

    /**
     * missing (no reading today), out (last reading out of range) or ok.
     */
    public function status(): string
    {
        return match (true) {
            $this->lastReading === null || ! $this->lastReading->taken_at->isToday() => 'missing',
            ! $this->lastReading->in_range => 'out',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }

    public static function celsius(float $temperature): string
    {
        return rtrim(rtrim(number_format($temperature, 1), '0'), '.').' °C';
    }
}
