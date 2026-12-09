<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One gritting round: which areas (their names at the time), the salt it
 * took and how cold it was.
 */
#[Fillable(['done_at', 'areas', 'salt_kg', 'air_temp_c', 'note', 'user_id'])]
class GrittingRun extends Model
{
    /** Salt in stock below this many kg is flagged. */
    public const LOW_SALT_KG = 500;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['done_at' => 'datetime', 'areas' => 'array', 'salt_kg' => 'integer', 'air_temp_c' => 'float', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Salt delivered less salt spread, in kg.
     */
    public static function saltInStock(): int
    {
        return (int) SaltDelivery::sum('kg') - (int) self::sum('salt_kg');
    }

    /**
     * The start of this winter: 1 October, last year's until October comes.
     */
    public static function winterStart(): CarbonImmutable
    {
        $today = CarbonImmutable::today();

        return $today->setDate($today->month >= 10 ? $today->year : $today->year - 1, 10, 1);
    }
}
