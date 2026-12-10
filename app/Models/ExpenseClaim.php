<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Money someone spent for work and wants back, approved by someone else.
 * Receipts are attachments of type "expense".
 */
#[Fillable(['user_id', 'spent_on', 'category', 'amount_cents', 'merchant', 'description', 'status', 'decided_by_id', 'decided_at', 'decision_note'])]
class ExpenseClaim extends Model
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'travel' => 'Travel and fares',
        'mileage' => 'Mileage',
        'parking' => 'Parking and tolls',
        'meals' => 'Meals',
        'accommodation' => 'Accommodation',
        'equipment' => 'Tools and equipment',
        'training' => 'Training and books',
        'other' => 'Other',
    ];

    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    /** Claims of this much or more need a receipt before they can be approved. */
    public const RECEIPT_NEEDED_FROM_CENTS = 2500;

    public const MAX_CENTS = 500000;

    public const CLAIM_WITHIN_DAYS = 90;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'decided_by_id' => 'integer', 'amount_cents' => 'integer', 'spent_on' => 'date', 'decided_at' => 'datetime'];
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
     * The journey a mileage claim pays for, when it was logged on the
     * Mileage page.
     *
     * @return HasOne<MileageJourney, $this>
     */
    public function mileageJourney(): HasOne
    {
        return $this->hasOne(MileageJourney::class);
    }

    /**
     * How many receipts each claim has, by claim id. Attachment ids are
     * strings, so this matches them as strings rather than joining.
     *
     * @param  iterable<ExpenseClaim>  $claims
     * @return array<int, int>
     */
    public static function receiptCounts(iterable $claims): array
    {
        $ids = collect($claims)->map(fn (ExpenseClaim $claim): string => (string) $claim->id)->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return StoredFile::where('attachable_type', 'expense')->whereIn('attachable_id', $ids->all())
            ->selectRaw('attachable_id, count(*) as receipts')->groupBy('attachable_id')->pluck('receipts', 'attachable_id')
            ->mapWithKeys(fn ($count, $id): array => [(int) $id => (int) $count])->all();
    }

    /**
     * Other people's claims waiting for a decision.
     *
     * @param  Builder<ExpenseClaim>  $query
     */
    public function scopeAwaiting(Builder $query, User $approver): void
    {
        $query->where('status', 'pending')->where('user_id', '!=', $approver->id);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function amount(): string
    {
        return PurchaseOrder::money($this->amount_cents);
    }

    /**
     * Mileage has no receipt: the journey is the record.
     */
    public function needsReceipt(): bool
    {
        return $this->category !== 'mileage' && $this->amount_cents >= self::RECEIPT_NEEDED_FROM_CENTS;
    }

    /**
     * Whether the claim is missing a receipt it needs.
     *
     * @param  array<int, int>|null  $receiptCounts  from receiptCounts(), to save a query per claim
     */
    public function isMissingReceipt(?array $receiptCounts = null): bool
    {
        $receiptCounts ??= self::receiptCounts([$this]);

        return $this->needsReceipt() && ($receiptCounts[$this->id] ?? 0) === 0;
    }

    /**
     * The claimant, and anyone who approves expenses.
     */
    public function isVisibleTo(User $person): bool
    {
        return $this->user_id === $person->id || $person->hasPermission('expenses.approve');
    }

    public function canBeDecidedBy(User $person): bool
    {
        return $this->status === 'pending' && $this->user_id !== $person->id && $person->hasPermission('expenses.approve');
    }

    public function canBeCancelledBy(User $person): bool
    {
        return $this->status === 'pending' && $this->user_id === $person->id;
    }
}
