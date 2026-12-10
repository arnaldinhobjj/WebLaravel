<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone trained and authorised to drive certain kinds of truck, until
 * their refresher is due.
 */
#[Fillable(['user_id', 'kinds', 'certificate', 'trained_on', 'expires_on'])]
class ForkliftOperator extends Model
{
    public const REFRESHER_YEARS = 3;

    public const EXPIRING_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'kinds' => 'array', 'trained_on' => 'date', 'expires_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * expired, expiring (within EXPIRING_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(self::EXPIRING_DAYS)) => 'expiring',
            default => 'ok',
        };
    }

    /**
     * Whether the licence is in date and covers that kind of truck.
     */
    public function mayDrive(string $kind): bool
    {
        return $this->status() !== 'expired' && in_array($kind, $this->kinds, true);
    }

    public function kindLabels(): string
    {
        return collect($this->kinds)->map(fn (string $kind): string => Forklift::KINDS[$kind] ?? $kind)->implode(', ');
    }
}
