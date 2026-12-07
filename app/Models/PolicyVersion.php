<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text of a policy as it was published at one version.
 */
#[Fillable(['policy_document_id', 'version', 'body', 'changes', 'published_by_id', 'published_at'])]
class PolicyVersion extends Model
{
    public $timestamps = false;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['policy_document_id' => 'integer', 'version' => 'integer', 'published_by_id' => 'integer', 'published_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_id');
    }
}
