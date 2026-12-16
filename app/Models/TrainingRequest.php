<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone asking to go on a course: pending until their manager decides,
 * then booked by a training administrator, then done once attended.
 */
#[Fillable(['user_id', 'training_course_id', 'title', 'provider', 'cost', 'wanted_by', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note', 'booked_on', 'booked_by_id', 'training_record_id'])]
class TrainingRequest extends Model
{
    /** @var array<string, string> */
    /**
     * Requests still waiting to be decided, booked or attended.
     *
     * @var list<string>
     */
    public const OPEN = ['pending', 'approved', 'booked'];

    public const STATUSES = [
        'pending' => 'Waiting for a decision',
        'approved' => 'Approved, to book',
        'booked' => 'Booked',
        'done' => 'Attended',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
    ];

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
            'user_id' => 'integer', 'training_course_id' => 'integer', 'cost' => 'decimal:2', 'wanted_by' => 'date',
            'decided_by_id' => 'integer', 'decided_at' => 'datetime', 'booked_on' => 'date', 'booked_by_id' => 'integer', 'training_record_id' => 'integer',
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
     * @return BelongsTo<TrainingCourse, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class, 'training_course_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_id');
    }

    public function name(): string
    {
        return $this->course?->name ?? (string) $this->title;
    }

    /**
     * The person, their manager and training administrators.
     */
    public function isVisibleTo(User $viewer): bool
    {
        return $viewer->can('training_requests.manage') || $this->user_id === $viewer->id || in_array((int) $this->user?->manager_id, $viewer->managerIdsCovered(), true);
    }

    /**
     * Their manager or a training administrator decides; never the person.
     */
    public function mayBeDecidedBy(User $viewer): bool
    {
        return $this->status === 'pending' && $this->user_id !== $viewer->id
            && ($viewer->can('training_requests.manage') || in_array((int) $this->user?->manager_id, $viewer->managerIdsCovered(), true));
    }
}
