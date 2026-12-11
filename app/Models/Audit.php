<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An internal audit on the programme: planned for a date, then recorded
 * with a summary and its findings, or cancelled.
 */
#[Fillable(['title', 'standard', 'scope', 'lead_auditor_id', 'planned_on', 'done_on', 'summary', 'status'])]
class Audit extends Model
{
    public const STATUSES = ['planned' => 'Planned', 'done' => 'Done', 'cancelled' => 'Cancelled'];

    public const TABS = ['planned' => 'Planned', 'done' => 'Done', 'findings' => 'Open findings'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lead_auditor_id' => 'integer', 'planned_on' => 'date', 'done_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leadAuditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_auditor_id');
    }

    /**
     * @return HasMany<AuditFinding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isPlanned(): bool
    {
        return $this->status === 'planned';
    }

    public function isLate(): bool
    {
        return $this->isPlanned() && $this->planned_on->lt(today());
    }
}
