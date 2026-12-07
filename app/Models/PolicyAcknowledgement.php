<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone confirming they read and understood one version of a policy.
 */
#[Fillable(['policy_document_id', 'version', 'user_id', 'acknowledged_at'])]
class PolicyAcknowledgement extends Model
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
        return ['policy_document_id' => 'integer', 'version' => 'integer', 'user_id' => 'integer', 'acknowledged_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
