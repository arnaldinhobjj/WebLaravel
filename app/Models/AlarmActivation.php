<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time a building's intruder alarm went off.
 */
#[Fillable(['building_id', 'activated_at', 'zone', 'cause', 'attended_by_id', 'attended_at', 'police_called', 'police_reference', 'reset_at', 'notes', 'recorded_by_id'])]
class AlarmActivation extends Model
{
    public const CAUSES = [
        'unknown' => 'Not known yet',
        'intruder' => 'Intruder or break-in',
        'false_alarm' => 'False alarm',
        'staff_error' => 'Set off by staff',
        'fault' => 'Fault',
        'test' => 'Planned test',
    ];

    /** Causes the police count against the site as false alarms. */
    public const FALSE_CAUSES = ['false_alarm', 'staff_error', 'fault'];

    /** False alarms are counted over this many days, as the police do. */
    public const FALSE_WINDOW_DAYS = 365;

    /** A building with this many false alarms in the window risks losing police response. */
    public const FALSE_LIMIT = 2;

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
            'building_id' => 'integer', 'attended_by_id' => 'integer', 'recorded_by_id' => 'integer',
            'activated_at' => 'datetime', 'attended_at' => 'datetime', 'reset_at' => 'datetime', 'police_called' => 'boolean',
        ];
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
    public function attendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_by_id');
    }

    /**
     * False alarms inside the counting window.
     *
     * @param  Builder<AlarmActivation>  $query
     */
    public function scopeCountedFalse(Builder $query): void
    {
        $query->whereIn('cause', self::FALSE_CAUSES)->where('activated_at', '>=', now()->subDays(self::FALSE_WINDOW_DAYS));
    }

    public function causeLabel(): string
    {
        return self::CAUSES[$this->cause] ?? $this->cause;
    }

    /**
     * Minutes from the alarm going off to someone arriving, if they did.
     */
    public function responseMinutes(): ?int
    {
        return $this->attended_at ? (int) $this->activated_at->diffInMinutes($this->attended_at) : null;
    }
}
