<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One week on the out-of-hours on-call rota, Monday to Sunday, with who is
 * on call and the number to ring.
 */
#[Fillable(['week_starting', 'user_id', 'phone', 'note'])]
class OnCallWeek extends Model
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
        return ['week_starting' => 'date', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The Monday of the week a day falls in.
     */
    public static function mondayOf(Carbon $day): Carbon
    {
        return $day->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /**
     * Whoever is on call this week, if anyone.
     */
    public static function current(): ?self
    {
        return self::with('user')->whereDate('week_starting', self::mondayOf(today()))->first();
    }
}
