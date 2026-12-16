<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone pressed the SOS button. Whoever is on call and the lone working
 * monitors are alerted at once, and again every few minutes until someone
 * says they are dealing with it. It stays open until it is resolved.
 */
#[Fillable(['user_id', 'lone_work_session_id', 'location', 'latitude', 'longitude', 'accuracy_metres', 'raised_at', 'acknowledged_by_id', 'acknowledged_at', 'resolved_by_id', 'resolved_at', 'resolve_note'])]
class SosAlert extends Model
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
        return [
            'user_id' => 'integer', 'lone_work_session_id' => 'integer', 'acknowledged_by_id' => 'integer', 'resolved_by_id' => 'integer',
            'latitude' => 'float', 'longitude' => 'float', 'accuracy_metres' => 'integer',
            'raised_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime',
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
     * @return BelongsTo<LoneWorkSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LoneWorkSession::class, 'lone_work_session_id');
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
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * A map link for the position the phone gave, if it gave one.
     */
    public function mapUrl(): ?string
    {
        return $this->latitude !== null && $this->longitude !== null
            ? 'https://www.openstreetmap.org/?mlat='.round($this->latitude, 6).'&mlon='.round($this->longitude, 6).'#map=18/'.round($this->latitude, 6).'/'.round($this->longitude, 6)
            : null;
    }

    /**
     * Where they are, in words: the lone working location, what they typed, or the map position.
     */
    public function whereabouts(): string
    {
        return $this->location ?: ($this->latitude !== null ? sprintf('%.5f, %.5f', $this->latitude, $this->longitude) : 'Location not known');
    }

    /**
     * Who may acknowledge and resolve it: lone working monitors and whoever is on call.
     */
    public static function canRespond(User $person): bool
    {
        return $person->can('lone_working.monitor') || OnCallWeek::current()?->user_id === $person->id;
    }
}
