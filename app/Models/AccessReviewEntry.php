<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One account in an access review, with the reviewer's decision and,
 * for a removal or change, when IT made it.
 */
#[Fillable(['access_review_id', 'account', 'user_id', 'access', 'access_after', 'decision', 'note', 'decided_at', 'actioned_at', 'actioned_by_id'])]
class AccessReviewEntry extends Model
{
    public const DECISIONS = ['keep' => 'Keep', 'remove' => 'Remove', 'change' => 'Change'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['access_review_id' => 'integer', 'user_id' => 'integer', 'actioned_by_id' => 'integer', 'decided_at' => 'datetime', 'actioned_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<AccessReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(AccessReview::class, 'access_review_id');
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
    public function actionedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actioned_by_id');
    }

    /**
     * To be removed or changed, and not done yet.
     */
    public function needsAction(): bool
    {
        return in_array($this->decision, ['remove', 'change'], true) && $this->actioned_at === null;
    }
}
