<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fire drill: when, where, how long everyone took to get out, and what to improve.
 */
#[Fillable(['held_at', 'building_id', 'evacuation_seconds', 'people_count', 'notes', 'user_id'])]
class FireDrill extends Model
{
    /** A drill is held at least this often. */
    public const EVERY_MONTHS = 6;

    /** Evacuations slower than this are flagged. */
    public const TARGET_SECONDS = 180;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'user_id' => 'integer', 'evacuation_seconds' => 'integer', 'people_count' => 'integer', 'held_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * "3 min 05 s".
     */
    public function evacuationTime(): string
    {
        return intdiv($this->evacuation_seconds, 60).' min '.str_pad((string) ($this->evacuation_seconds % 60), 2, '0', STR_PAD_LEFT).' s';
    }

    public function isSlow(): bool
    {
        return $this->evacuation_seconds > self::TARGET_SECONDS;
    }
}
