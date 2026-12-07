<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A copy of a key given to someone, until it is handed back.
 */
#[Fillable(['site_key_id', 'user_id', 'issued_by_id', 'due_back_on', 'purpose', 'returned_at', 'received_by_id'])]
class KeyIssue extends Model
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
        return ['site_key_id' => 'integer', 'user_id' => 'integer', 'issued_by_id' => 'integer', 'received_by_id' => 'integer', 'due_back_on' => 'date', 'returned_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<SiteKey, $this>
     */
    public function siteKey(): BelongsTo
    {
        return $this->belongsTo(SiteKey::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /**
     * Still out after the day it was due back.
     *
     * @param  Builder<KeyIssue>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNull('returned_at')->whereNotNull('due_back_on')->where('due_back_on', '<', today()->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->returned_at === null && $this->due_back_on !== null && $this->due_back_on->lt(today());
    }
}
