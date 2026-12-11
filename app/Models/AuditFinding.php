<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something an audit found. Nonconformities need an owner and a date to
 * be put right by; observations and opportunities may have one.
 */
#[Fillable(['audit_id', 'kind', 'description', 'owner_id', 'due_on', 'closed_on', 'closure_note', 'closed_by_id'])]
class AuditFinding extends Model
{
    public const KINDS = [
        'major' => 'Major nonconformity',
        'minor' => 'Minor nonconformity',
        'observation' => 'Observation',
        'opportunity' => 'Opportunity to improve',
    ];

    /** Kinds that have to be put right by a date. */
    public const NONCONFORMITIES = ['major', 'minor'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['audit_id' => 'integer', 'owner_id' => 'integer', 'closed_by_id' => 'integer', 'due_on' => 'date', 'closed_on' => 'date'];
    }

    /**
     * @return BelongsTo<Audit, $this>
     */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_on');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function isNonconformity(): bool
    {
        return in_array($this->kind, self::NONCONFORMITIES, true);
    }

    public function isOpen(): bool
    {
        return $this->closed_on === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_on !== null && $this->due_on->lt(today());
    }

    public function mayBeClosedBy(User $user): bool
    {
        return $this->isOpen() && ($user->hasPermission('audits.edit') || $this->owner_id === $user->id);
    }
}
