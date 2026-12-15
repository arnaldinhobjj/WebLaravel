<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to who can do what: a tag, department or person created,
 * changed, deleted, deactivated or reactivated, and by whom (null when it
 * happened automatically).
 */
#[Fillable(['user_id', 'subject_type', 'subject_id', 'subject_name', 'action', 'details'])]
class AccessChange extends Model
{
    /** What a change can be about, and the permission needed to see it. */
    public const SUBJECTS = ['tag' => 'tags.view', 'department' => 'departments.view', 'person' => 'people.view'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'subject_id' => 'integer', 'details' => 'array'];
    }

    /**
     * Who made the change.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
