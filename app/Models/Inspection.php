<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One inspection carried out against a checklist: its items are copied from
 * the template when it starts, then answered pass, fail or not applicable.
 */
#[Fillable(['inspection_template_id', 'title', 'building_id', 'location', 'user_id', 'completed_at', 'notes', 'inspection_schedule_id', 'due_on'])]
class Inspection extends Model
{
    /** @var array<string, string> */
    public const TABS = ['open' => 'In progress', 'failed' => 'With failures', 'done' => 'Done'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['inspection_template_id' => 'integer', 'building_id' => 'integer', 'user_id' => 'integer', 'completed_at' => 'datetime', 'inspection_schedule_id' => 'integer', 'due_on' => 'date'];
    }

    /**
     * @return BelongsTo<InspectionTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
    }

    /**
     * @return BelongsTo<InspectionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(InspectionSchedule::class, 'inspection_schedule_id');
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<InspectionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('position');
    }

    /**
     * Start an inspection from a checklist, copying its items.
     *
     * @param  array{building_id?: int|null, location?: string|null, inspection_schedule_id?: int|null, due_on?: mixed}  $where
     */
    public static function start(InspectionTemplate $template, User $inspector, array $where = []): self
    {
        $inspection = self::create([
            'inspection_template_id' => $template->id, 'title' => $template->name, 'user_id' => $inspector->id,
            'building_id' => $where['building_id'] ?? null, 'location' => $where['location'] ?? null,
            'inspection_schedule_id' => $where['inspection_schedule_id'] ?? null, 'due_on' => $where['due_on'] ?? null,
        ]);
        $parent = null;
        foreach (array_values($template->items) as $position => $line) {
            ['question' => $question, 'show_when' => $showWhen] = InspectionTemplate::parseItem($line);
            $item = $inspection->items()->create([
                'position' => $position + 1, 'question' => $question,
                'parent_id' => $showWhen === null ? null : $parent?->id, 'show_when' => $parent === null ? null : $showWhen,
            ]);
            $parent = $showWhen === null ? $item : $parent;
        }

        return $inspection;
    }

    /**
     * @param  Builder<Inspection>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereNull('completed_at'),
            'failed' => $query->whereNotNull('completed_at')->whereHas('items', fn (Builder $items) => $items->where('result', InspectionItem::FAIL)),
            'done' => $query->whereNotNull('completed_at'),
            default => null,
        };
    }

    public function isDone(): bool
    {
        return $this->completed_at !== null;
    }

    public function whereLabel(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }

    /**
     * Whether the person may answer items: whoever started it, while it is open.
     */
    public function canBeAnsweredBy(User $person): bool
    {
        return ! $this->isDone() && ($this->user_id === $person->id || $person->hasPermission('inspections.edit'));
    }
}
