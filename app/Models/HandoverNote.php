<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note left at the end of a shift for the next one. The next shift marks
 * it read; a follow-up stays open on the page until someone resolves it.
 */
#[Fillable(['shift', 'user_id', 'written_at', 'body', 'follow_up', 'acknowledged_by_id', 'acknowledged_at', 'resolved_by_id', 'resolved_at'])]
class HandoverNote extends Model
{
    /**
     * @var array<string, string>
     */
    public const SHIFTS = ['early' => 'Early', 'late' => 'Late', 'night' => 'Night'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'acknowledged_by_id' => 'integer', 'resolved_by_id' => 'integer',
            'written_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    /**
     * Notes with a follow-up nobody has resolved yet.
     *
     * @param  Builder<HandoverNote>  $query
     */
    public function scopeOpenFollowUps(Builder $query): void
    {
        $query->whereNotNull('follow_up')->whereNull('resolved_at');
    }

    public function shiftLabel(): string
    {
        return self::SHIFTS[$this->shift] ?? $this->shift;
    }

    /**
     * The shift that is on now: early 06:00–14:00, late 14:00–22:00, night otherwise.
     */
    public static function currentShift(): string
    {
        $hour = now()->hour;

        return match (true) {
            $hour >= 6 && $hour < 14 => 'early',
            $hour >= 14 && $hour < 22 => 'late',
            default => 'night',
        };
    }
}
