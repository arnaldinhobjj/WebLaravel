<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One inspection of a fire door: passed, or the checks it failed.
 */
#[Fillable(['inspected_on', 'passed', 'faults', 'notes', 'user_id'])]
class FireDoorInspection extends Model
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
        return ['fire_door_id' => 'integer', 'inspected_on' => 'date', 'passed' => 'boolean', 'faults' => 'array'];
    }

    /**
     * @return BelongsTo<FireDoor, $this>
     */
    public function door(): BelongsTo
    {
        return $this->belongsTo(FireDoor::class, 'fire_door_id');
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
        return collect($this->faults ?? [])->map(fn (string $key): string => FireDoor::CHECKS[$key] ?? $key)->values()->all();
    }
}
