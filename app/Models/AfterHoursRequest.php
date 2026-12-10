<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to be on site outside normal hours.
 */
#[Fillable(['user_id', 'building_id', 'area', 'starts_at', 'ends_at', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note'])]
class AfterHoursRequest extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    /** Normal hours, Monday to Friday; anything else is out of hours. */
    public const OPENS_AT = 7;

    public const CLOSES_AT = 19;

    /** The longest single visit, in hours. */
    public const MAX_HOURS = 16;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'decided_at' => 'datetime', 'building_id' => 'integer'];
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
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * Pending or approved: still standing.
     *
     * @param  Builder<AfterHoursRequest>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', ['pending', 'approved']);
    }

    /**
     * Overlapping the given window.
     *
     * @param  Builder<AfterHoursRequest>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $until): void
    {
        $query->where('starts_at', '<', $until)->where('ends_at', '>', $from);
    }

    /**
     * Tonight: from now until normal hours next start (tomorrow morning, or
     * Monday morning over a weekend).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function tonight(): array
    {
        $now = CarbonImmutable::now();
        $until = $now->startOfDay()->setTime(self::OPENS_AT, 0);
        while ($until->lte($now) || $until->isWeekend()) {
            $until = $until->addDay();
        }

        return [$now, $until];
    }

    /**
     * Whether any part of the window falls outside normal weekday hours.
     */
    public static function isOutOfHours(CarbonInterface $from, CarbonInterface $until): bool
    {
        $day = CarbonImmutable::instance($from)->startOfDay();
        while ($day->lt($until)) {
            if ($day->isWeekend()) {
                return true;
            }
            $opens = $day->setTime(self::OPENS_AT, 0);
            $closes = $day->setTime(self::CLOSES_AT, 0);
            if (($from->lt($opens) && $until->gt($day)) || ($until->gt($closes) && $from->lt($day->addDay()))) {
                return true;
            }
            $day = $day->addDay();
        }

        return false;
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->area])->filter()->implode(' · ');
    }

    public function when(): string
    {
        return $this->starts_at->isSameDay($this->ends_at)
            ? $this->starts_at->format('D j M, H:i').'–'.$this->ends_at->format('H:i')
            : $this->starts_at->format('D j M H:i').' – '.$this->ends_at->format('D j M H:i');
    }
}
