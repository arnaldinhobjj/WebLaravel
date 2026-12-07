<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Extra hours someone worked on a day, claimed at a rate and approved by
 * someone else.
 */
#[Fillable(['user_id', 'worked_on', 'hours', 'rate', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note'])]
class OvertimeClaim extends Model
{
    /** @var array<string, string> */
    public const RATES = ['1.0' => 'Plain time', '1.5' => 'Time and a half', '2.0' => 'Double time'];

    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    public const MAX_HOURS_PER_DAY = 16;

    public const CLAIM_WITHIN_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'decided_by_id' => 'integer', 'worked_on' => 'date', 'hours' => 'float', 'rate' => 'float', 'decided_at' => 'datetime'];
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
     * Other people's claims waiting for a decision.
     *
     * @param  Builder<OvertimeClaim>  $query
     */
    public function scopeAwaiting(Builder $query, User $approver): void
    {
        $query->where('status', 'pending')->where('user_id', '!=', $approver->id);
    }

    public function rateLabel(): string
    {
        return self::RATES[number_format($this->rate, 1, '.', '')] ?? '×'.$this->rate;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Hours as people say them: "2", "1.5", "0.25".
     */
    public static function formatHours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
    }

    public function canBeDecidedBy(User $person): bool
    {
        return $this->status === 'pending' && $this->user_id !== $person->id && $person->hasPermission('overtime.approve');
    }

    public function canBeCancelledBy(User $person): bool
    {
        return $this->status === 'pending' && $this->user_id === $person->id;
    }
}
