<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records got rid of under a retention rule: what, how, and who saw it.
 */
#[Fillable(['retention_rule_id', 'disposed_on', 'what', 'method', 'certificate_reference', 'witnessed_by_id', 'disposed_by_id'])]
class RetentionDisposal extends Model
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
        return ['retention_rule_id' => 'integer', 'witnessed_by_id' => 'integer', 'disposed_by_id' => 'integer', 'disposed_on' => 'date'];
    }

    /**
     * @return BelongsTo<RetentionRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RetentionRule::class, 'retention_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function witnessedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'witnessed_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function disposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by_id');
    }

    public function methodLabel(): string
    {
        return RetentionRule::DISPOSALS[$this->method] ?? $this->method;
    }
}
