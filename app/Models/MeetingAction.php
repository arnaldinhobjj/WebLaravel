<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something agreed at a meeting, for someone to do by a date.
 */
#[Fillable(['meeting_id', 'description', 'owner_id', 'due_on', 'done_at', 'done_by_id'])]
class MeetingAction extends Model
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
        return ['meeting_id' => 'integer', 'owner_id' => 'integer', 'done_by_id' => 'integer', 'due_on' => 'date', 'done_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @param  Builder<MeetingAction>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('done_at');
    }

    public function isOverdue(): bool
    {
        return $this->done_at === null && $this->due_on !== null && $this->due_on->lt(today());
    }
}
