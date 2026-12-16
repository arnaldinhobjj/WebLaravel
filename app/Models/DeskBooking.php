<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A desk booked by someone for one day. A desk has one booking a day, and a
 * person books one desk a day. They check in when they arrive; see DeskRelease.
 */
#[Fillable(['desk_id', 'user_id', 'booked_on'])]
class DeskBooking extends Model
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
        return ['desk_id' => 'integer', 'user_id' => 'integer', 'booked_on' => 'date', 'checked_in_at' => 'datetime'];
    }

    /**
     * Today's booking that its person can still check in to.
     */
    public function canCheckIn(): bool
    {
        return $this->booked_on->isToday() && $this->checked_in_at === null;
    }

    /**
     * @return BelongsTo<Desk, $this>
     */
    public function desk(): BelongsTo
    {
        return $this->belongsTo(Desk::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
