<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A system that is down or struggling, from when it started to when it
 * was fixed and why it happened.
 */
#[Fillable(['service', 'impact', 'summary', 'started_at', 'resolved_at', 'cause', 'status', 'reported_by_id'])]
class ServiceOutage extends Model
{
    public const IMPACTS = ['down' => 'Down', 'degraded' => 'Slow or partly working'];

    /**
     * How far back an outage can be logged as having started.
     */
    public const LOOKBACK_DAYS = 7;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reported_by_id' => 'integer', 'started_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return HasMany<ServiceOutageUpdate, $this>
     */
    public function updates(): HasMany
    {
        return $this->hasMany(ServiceOutageUpdate::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<ServiceOutageUpdate, $this>
     */
    public function latestUpdate(): HasOne
    {
        return $this->hasOne(ServiceOutageUpdate::class)->latestOfMany();
    }

    public function impactLabel(): string
    {
        return self::IMPACTS[$this->impact] ?? $this->impact;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Minutes it lasted, or has lasted so far, within the given window.
     */
    public function minutesBetween(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        $start = $from !== null && $from->gt($this->started_at) ? $from : $this->started_at;
        $end = $this->resolved_at ?? now();
        $end = $to !== null && $to->lt($end) ? $to : $end;

        return max(0, (int) floor($start->diffInMinutes($end, false)));
    }

    public static function durationLabel(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }
        $hours = intdiv($minutes, 60);
        if ($hours >= 48) {
            return intdiv($hours, 24).' days '.($hours % 24).' h';
        }

        return $hours.' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
    }
}
