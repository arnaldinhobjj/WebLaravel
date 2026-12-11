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
#[Fillable(['service', 'impact', 'initial_impact', 'summary', 'started_at', 'resolved_at', 'cause', 'status', 'reported_by_id'])]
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
     * The open key is the service while it's open, so a second open outage
     * for the same service breaks the unique index; it's cleared on closing.
     */
    protected static function booted(): void
    {
        static::saving(function (self $outage): void {
            $outage->open_key = self::openKeyFor($outage->status === 'open' ? $outage->service : null);
        });
    }

    /**
     * The key an open outage of this service has: its name in lower case.
     */
    public static function openKeyFor(?string $service): ?string
    {
        return $service === null ? null : mb_strtolower(trim($service));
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

    /**
     * Minutes down and minutes struggling within the given window, from the
     * impact it started with and each update that changed it.
     *
     * @return array{down: int, degraded: int}
     */
    public function impactMinutesBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $end = ($this->resolved_at ?? now())->toImmutable();
        $impact = $this->initial_impact ?? $this->impact;
        $since = $this->started_at->toImmutable();
        $seconds = ['down' => 0, 'degraded' => 0];
        $add = function (string $impact, CarbonInterface $start, CarbonInterface $stop) use (&$seconds, $from, $to): void {
            $start = $start->max($from);
            $stop = $stop->min($to);
            if (isset($seconds[$impact]) && $stop->gt($start)) {
                $seconds[$impact] += (int) $start->diffInSeconds($stop);
            }
        };

        foreach ($this->updates->sortBy([['created_at', 'asc'], ['id', 'asc']]) as $update) {
            if ($update->impact === null || $update->impact === $impact) {
                continue;
            }
            $at = $update->created_at->toImmutable()->max($since)->min($end);
            $add($impact, $since, $at);
            [$impact, $since] = [$update->impact, $at];
        }
        $add($impact, $since, $end);

        return array_map(fn (int $total): int => intdiv($total, 60), $seconds);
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
