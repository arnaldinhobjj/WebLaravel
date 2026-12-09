<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A talk with someone back from sick leave: how they are, whether they are
 * fit to work and anything that should change to help them.
 */
#[Fillable(['leave_request_id', 'interviewer_id', 'held_on', 'fit_for_work', 'adjustments', 'notes'])]
class ReturnToWorkInterview extends Model
{
    /** Sick leave that ended longer ago than this no longer shows as due. */
    public const DUE_WITHIN_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['leave_request_id' => 'integer', 'interviewer_id' => 'integer', 'held_on' => 'date', 'fit_for_work' => 'boolean'];
    }

    /**
     * @return BelongsTo<LeaveRequest, $this>
     */
    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
