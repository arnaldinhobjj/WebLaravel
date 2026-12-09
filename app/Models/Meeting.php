<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The minutes of a meeting.
 */
#[Fillable(['title', 'held_on', 'notes', 'user_id'])]
class Meeting extends Model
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
        return ['held_on' => 'date', 'user_id' => 'integer'];
    }

    /**
     * Who wrote it up.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_attendees')->orderBy('name');
    }

    /**
     * @return HasMany<MeetingAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(MeetingAction::class)->orderBy('id');
    }

    /**
     * The person who wrote it up, or anyone who edits meetings.
     */
    public function isEditableBy(User $user): bool
    {
        return $this->user_id === $user->id || $user->can('meetings.edit');
    }
}
