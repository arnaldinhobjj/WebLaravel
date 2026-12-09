<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A tap or shower on the water hygiene log. Every outlet has its temperature
 * taken monthly; little-used outlets are also flushed weekly so water doesn't
 * stand in the pipes. Hot water below 50°C or cold above 20°C lets
 * legionella grow, so those readings are flagged.
 */
#[Fillable(['name', 'building_id', 'supply', 'little_used'])]
class WaterOutlet extends Model
{
    /**
     * @var array<string, string>
     */
    public const SUPPLIES = ['hot' => 'Hot', 'cold' => 'Cold'];

    /** Hot water should be at least this, in °C. */
    public const HOT_MIN = 50;

    /** Cold water should be no more than this, in °C. */
    public const COLD_MAX = 20;

    public const FLUSH_EVERY_DAYS = 7;

    public const TEMPERATURE_EVERY_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'little_used' => 'boolean'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<WaterCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(WaterCheck::class);
    }

    /**
     * @return HasOne<WaterCheck, $this>
     */
    public function lastFlush(): HasOne
    {
        return $this->hasOne(WaterCheck::class)->ofMany(['checked_at' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'flush'));
    }

    /**
     * @return HasOne<WaterCheck, $this>
     */
    public function lastTemperature(): HasOne
    {
        return $this->hasOne(WaterCheck::class)->ofMany(['checked_at' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'temperature'));
    }

    public function supplyLabel(): string
    {
        return self::SUPPLIES[$this->supply] ?? $this->supply;
    }

    /**
     * Whether a reading is outside the safe range for this outlet.
     */
    public function isOutOfRange(float $temperature): bool
    {
        return $this->supply === 'hot' ? $temperature < self::HOT_MIN : $temperature > self::COLD_MAX;
    }

    /**
     * The safe range, for display: "50°C or more" or "20°C or less".
     */
    public function safeRange(): string
    {
        return $this->supply === 'hot' ? self::HOT_MIN.'°C or more' : self::COLD_MAX.'°C or less';
    }

    /**
     * When it next needs flushing; null when it doesn't need flushing at all.
     * A little-used outlet never flushed is due today.
     */
    public function flushDueOn(): ?Carbon
    {
        if (! $this->little_used) {
            return null;
        }

        return $this->lastFlush?->checked_at->copy()->startOfDay()->addDays(self::FLUSH_EVERY_DAYS) ?? today();
    }

    /**
     * When its temperature is next due; today if it has never been taken.
     */
    public function temperatureDueOn(): Carbon
    {
        return $this->lastTemperature?->checked_at->copy()->startOfDay()->addDays(self::TEMPERATURE_EVERY_DAYS) ?? today();
    }

    public function isFlushOverdue(): bool
    {
        return $this->little_used && ($this->lastFlush === null || $this->flushDueOn()->lt(today()));
    }

    public function isTemperatureOverdue(): bool
    {
        return $this->lastTemperature === null || $this->temperatureDueOn()->lt(today());
    }

    /**
     * Whether the latest temperature reading was out of range.
     */
    public function hasBadReading(): bool
    {
        return $this->lastTemperature !== null && $this->isOutOfRange((float) $this->lastTemperature->temperature);
    }

    public function needsAttention(): bool
    {
        return $this->isFlushOverdue() || $this->isTemperatureOverdue() || $this->hasBadReading();
    }
}
