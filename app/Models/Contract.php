<?php

namespace App\Models;

use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agreement with a supplier. One that renews by itself rolls on by
 * `renewal_months` at each end date unless notice is given `notice_days`
 * before; one that doesn't simply ends. No end date means open-ended.
 */
#[Fillable(['supplier_id', 'title', 'reference', 'starts_on', 'ends_on', 'notice_days', 'auto_renews', 'renewal_months', 'annual_value_cents', 'owner_id', 'notes'])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const TABS = ['running' => 'Running', 'decide' => 'Decide soon', 'ended' => 'Ended', 'all' => 'All'];

    /** A contract needs a decision when its notice date is this close. */
    public const DECIDE_WITHIN_DAYS = 45;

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
            'supplier_id' => 'integer',
            'owner_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'notice_days' => 'integer',
            'auto_renews' => 'boolean',
            'renewal_months' => 'integer',
            'annual_value_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * When the current term ends: the end date, or for one that renews by
     * itself, the first renewal date from today on. Null when open-ended.
     */
    public function currentEnd(): ?Carbon
    {
        if ($this->ends_on === null) {
            return null;
        }

        $end = $this->ends_on->copy();
        if ($this->auto_renews && $this->renewal_months > 0) {
            while ($end->lt(today())) {
                $end->addMonthsNoOverflow($this->renewal_months);
            }
        }

        return $end;
    }

    /**
     * The last day to give notice so the current term is the last one.
     */
    public function noticeBy(): ?Carbon
    {
        return $this->currentEnd()?->subDays($this->notice_days);
    }

    public function hasEnded(): bool
    {
        return ! $this->auto_renews && $this->ends_on !== null && $this->ends_on->lt(today());
    }

    /**
     * Whether its notice date is near or has just passed: time to decide
     * whether to keep it.
     */
    public function needsDecision(): bool
    {
        $noticeBy = $this->noticeBy();

        return ! $this->hasEnded() && $noticeBy !== null && $noticeBy->lte(today()->addDays(self::DECIDE_WITHIN_DAYS));
    }

    public function inTab(string $tab): bool
    {
        return match ($tab) {
            'running' => ! $this->hasEnded(),
            'decide' => $this->needsDecision(),
            'ended' => $this->hasEnded(),
            default => true,
        };
    }

    /**
     * The state in a few words, e.g. "Renews 1 Mar 2027" or "Ended".
     */
    public function stateLabel(): string
    {
        if ($this->hasEnded()) {
            return 'Ended';
        }
        $end = $this->currentEnd();
        if ($end === null) {
            return 'Open-ended';
        }

        return ($this->auto_renews ? 'Renews ' : 'Ends ').$end->format('j M Y');
    }
}
