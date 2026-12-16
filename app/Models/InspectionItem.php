<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One line of an inspection and how it went.
 */
#[Fillable(['inspection_id', 'position', 'question', 'result', 'note', 'parent_id', 'show_when'])]
class InspectionItem extends Model
{
    public const PASS = 'pass';

    public const FAIL = 'fail';

    public const NOT_APPLICABLE = 'na';

    /** @var array<string, string> */
    public const RESULTS = [self::PASS => 'Pass', self::FAIL => 'Fail', self::NOT_APPLICABLE => 'N/A'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['inspection_id' => 'integer', 'position' => 'integer', 'parent_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /**
     * @return HasMany<CorrectiveAction, $this>
     */
    public function correctiveActions(): HasMany
    {
        return $this->hasMany(CorrectiveAction::class);
    }

    public function isFollowUp(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * Whether the item is part of the inspection: main items always, a
     * follow-up when the item it follows got the answer that asks it.
     *
     * @param  Collection<int, InspectionItem>  $items  the inspection's items, by id
     */
    public function isAsked(Collection $items): bool
    {
        return ! $this->isFollowUp() || $items->get($this->parent_id)?->result === $this->show_when;
    }

    public function failed(): bool
    {
        return $this->result === self::FAIL;
    }
}
