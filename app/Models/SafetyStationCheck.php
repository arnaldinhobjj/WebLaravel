<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check of an eyewash station, shower or spill kit: passed, or what was wrong.
 */
#[Fillable(['checked_on', 'passed', 'faults', 'notes', 'user_id'])]
class SafetyStationCheck extends Model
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
        return ['safety_station_id' => 'integer', 'checked_on' => 'date', 'passed' => 'boolean', 'faults' => 'array'];
    }

    /**
     * @return BelongsTo<SafetyStation, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(SafetyStation::class, 'safety_station_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The failed checks, in words.
     *
     * @return list<string>
     */
    public function faultLabels(): array
    {
        return collect($this->faults ?? [])->map(fn (string $key): string => SafetyStation::CHECKS[$key] ?? $key)->values()->all();
    }
}
