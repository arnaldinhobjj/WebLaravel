<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A complaint from a customer or member of the public. Acknowledged within
 * ACKNOWLEDGE_WITHIN_WORKING_DAYS and answered within
 * RESPOND_WITHIN_WORKING_DAYS of arriving, or of being escalated when the
 * complainant wasn't satisfied with the answer.
 */
#[Fillable(['complainant', 'contact', 'received_on', 'channel', 'category', 'summary', 'details', 'owner_id', 'acknowledged_on', 'status', 'escalated_on', 'escalation_note', 'outcome', 'response', 'remedy_cents', 'resolved_on', 'logged_by_id'])]
class Complaint extends Model
{
    public const CHANNELS = ['email' => 'Email', 'phone' => 'Phone', 'letter' => 'Letter', 'in_person' => 'In person', 'web' => 'Website', 'social' => 'Social media'];

    public const CATEGORIES = ['service' => 'Service', 'product' => 'Product', 'delivery' => 'Delivery', 'staff' => 'Staff conduct', 'billing' => 'Billing', 'other' => 'Other'];

    public const OUTCOMES = ['upheld' => 'Upheld', 'partly' => 'Partly upheld', 'not_upheld' => 'Not upheld'];

    public const STATUSES = ['open' => 'Open', 'escalated' => 'Escalated', 'resolved' => 'Resolved'];

    public const TABS = ['open' => 'Open', 'overdue' => 'Overdue', 'resolved' => 'Resolved'];

    public const ACKNOWLEDGE_WITHIN_WORKING_DAYS = 2;

    public const RESPOND_WITHIN_WORKING_DAYS = 20;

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
            'owner_id' => 'integer', 'logged_by_id' => 'integer', 'remedy_cents' => 'integer',
            'received_on' => 'date', 'acknowledged_on' => 'date', 'escalated_on' => 'date', 'resolved_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['open', 'escalated']);
    }

    public function reference(): string
    {
        return 'CMP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'escalated'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function outcomeLabel(): ?string
    {
        return $this->outcome === null ? null : (self::OUTCOMES[$this->outcome] ?? $this->outcome);
    }

    public function acknowledgeBy(): CarbonInterface
    {
        return $this->received_on->copy()->addWeekdays(self::ACKNOWLEDGE_WITHIN_WORKING_DAYS);
    }

    public function isAcknowledgementLate(): bool
    {
        return $this->isOpen() && $this->acknowledged_on === null && $this->acknowledgeBy()->lt(today());
    }

    /**
     * Twenty working days from arriving, or from being escalated.
     */
    public function respondBy(): CarbonInterface
    {
        return ($this->escalated_on ?? $this->received_on)->copy()->addWeekdays(self::RESPOND_WITHIN_WORKING_DAYS);
    }

    public function isResponseLate(): bool
    {
        return $this->isOpen() && $this->respondBy()->lt(today());
    }

    public function isOverdue(): bool
    {
        return $this->isAcknowledgementLate() || $this->isResponseLate();
    }
}
