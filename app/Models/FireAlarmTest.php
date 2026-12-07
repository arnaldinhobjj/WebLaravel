<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One weekly fire alarm test: which call point set it off and whether the
 * alarm sounded everywhere it should.
 */
#[Fillable(['fire_call_point_id', 'tested_at', 'passed', 'note', 'user_id'])]
class FireAlarmTest extends Model
{
    /** The alarm is tested at least this often. */
    public const EVERY_DAYS = 7;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fire_call_point_id' => 'integer', 'user_id' => 'integer', 'tested_at' => 'datetime', 'passed' => 'boolean'];
    }

    /**
     * When the next weekly test is due, or null when the alarm has never been tested.
     */
    public static function nextDue(): ?CarbonInterface
    {
        $last = self::max('tested_at');

        return $last === null ? null : Carbon::parse($last)->startOfDay()->addDays(self::EVERY_DAYS);
    }

    /**
     * @return BelongsTo<FireCallPoint, $this>
     */
    public function callPoint(): BelongsTo
    {
        return $this->belongsTo(FireCallPoint::class, 'fire_call_point_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
