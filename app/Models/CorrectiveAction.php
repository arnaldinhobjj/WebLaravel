<?php

namespace App\Models;

use Database\Factories\CorrectiveActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something to do so an incident doesn't happen again or a risk gets
 * smaller: who does it and by when, and how it was done.
 */
#[Fillable(['incident_id', 'risk_id', 'inspection_item_id', 'title', 'owner_id', 'due_on', 'created_by_id', 'done_at', 'done_by_id', 'done_note'])]
class CorrectiveAction extends Model
{
    /** @use HasFactory<CorrectiveActionFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const TABS = ['mine' => 'Mine', 'open' => 'Open', 'overdue' => 'Overdue', 'done' => 'Done'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['incident_id' => 'integer', 'risk_id' => 'integer', 'inspection_item_id' => 'integer', 'owner_id' => 'integer', 'created_by_id' => 'integer', 'done_by_id' => 'integer', 'due_on' => 'date', 'done_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * @return BelongsTo<Risk, $this>
     */
    public function risk(): BelongsTo
    {
        return $this->belongsTo(Risk::class);
    }

    /**
     * @return BelongsTo<InspectionItem, $this>
     */
    public function inspectionItem(): BelongsTo
    {
        return $this->belongsTo(InspectionItem::class);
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
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }

    /**
     * Actions the person may see: their own, plus those of the incidents and
     * risks they can see in full.
     *
     * @param  Builder<CorrectiveAction>  $query
     */
    public function scopeVisibleTo(Builder $query, User $person): void
    {
        $query->where(function (Builder $visible) use ($person): void {
            $visible->where('owner_id', $person->id);
            if ($person->hasPermission('incidents.view_all')) {
                $visible->orWhereNotNull('incident_id');
            }
            if ($person->hasPermission('risks.view')) {
                $visible->orWhereNotNull('risk_id');
            }
            if ($person->hasPermission('inspections.view')) {
                $visible->orWhereNotNull('inspection_item_id');
            }
        });
    }

    /**
     * @param  Builder<CorrectiveAction>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'mine' => $query->where('owner_id', $me->id)->whereNull('done_at'),
            'open' => $query->whereNull('done_at'),
            'overdue' => $query->whereNull('done_at')->where('due_on', '<', today()->toDateString()),
            'done' => $query->whereNotNull('done_at'),
            default => null,
        };
    }

    public function isOverdue(): bool
    {
        return $this->done_at === null && $this->due_on->lt(today());
    }

    /**
     * Whether the person edits whatever the action came from.
     */
    public function isManagedBy(User $person): bool
    {
        return match (true) {
            $this->incident_id !== null => $person->hasPermission('incidents.edit'),
            $this->risk_id !== null => $person->hasPermission('risks.edit'),
            default => $person->hasPermission('inspections.edit'),
        };
    }

    /**
     * Its owner, or whoever edits the incident or risk.
     */
    public function canBeCompletedBy(User $person): bool
    {
        return $this->done_at === null && ($this->owner_id === $person->id || $this->isManagedBy($person));
    }

    /**
     * "Incident #12", "Risk: Forklift strikes a pedestrian" or
     * "Inspection #4: Monthly first aid check", for lists.
     */
    public function sourceLabel(): string
    {
        return match (true) {
            $this->incident_id !== null => "Incident #{$this->incident_id}".($this->incident ? ": {$this->incident->title}" : ''),
            $this->risk_id !== null => 'Risk: '.($this->risk?->title ?? '—'),
            default => 'Inspection #'.($this->inspectionItem?->inspection_id ?? '—').($this->inspectionItem?->inspection ? ": {$this->inspectionItem->inspection->title}" : ''),
        };
    }

    public function sourceUrl(): ?string
    {
        return match (true) {
            $this->incident_id !== null => route('incidents.show', $this->incident_id),
            $this->risk_id !== null => route('risks.show', $this->risk_id),
            $this->inspectionItem !== null => route('inspections.show', $this->inspectionItem->inspection_id),
            default => null,
        };
    }
}
