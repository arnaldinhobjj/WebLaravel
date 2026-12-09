<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A place on the cleaning schedule, cleaned daily, weekly or monthly. It is
 * due again that long after it was last signed off; never cleaned is due now.
 */
#[Fillable(['name', 'building_id', 'frequency', 'instructions'])]
class CleaningArea extends Model
{
    /**
     * @var array<string, array{label: string, every: string, days: int}>
     */
    public const FREQUENCIES = [
        'daily' => ['label' => 'Daily', 'every' => 'Day', 'days' => 1],
        'weekly' => ['label' => 'Weekly', 'every' => 'Week', 'days' => 7],
        'monthly' => ['label' => 'Monthly', 'every' => 'Month', 'days' => 30],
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
        return ['building_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<CleaningLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(CleaningLog::class)->latest('cleaned_at');
    }

    /**
     * @return HasOne<CleaningLog, $this>
     */
    public function lastClean(): HasOne
    {
        return $this->hasOne(CleaningLog::class)->ofMany(['cleaned_at' => 'max', 'id' => 'max']);
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency]['label'] ?? $this->frequency;
    }

    /**
     * "Day", "Week" or "Month", for an "Every" column.
     */
    public function every(): string
    {
        return self::FREQUENCIES[$this->frequency]['every'] ?? $this->frequency;
    }

    /**
     * The day it should next be cleaned by; null when it never has been.
     */
    public function dueOn(): ?Carbon
    {
        return $this->lastClean?->cleaned_at->copy()->startOfDay()->addDays(self::FREQUENCIES[$this->frequency]['days'] ?? 1);
    }

    public function isOverdue(): bool
    {
        $due = $this->dueOn();

        return $due === null || $due->lt(today());
    }
}
