<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone saw signs of pests; open until it is dealt with.
 */
#[Fillable(['building_id', 'location', 'pest', 'note', 'reported_by_id', 'resolved_at', 'resolved_by_id', 'resolution', 'pest_visit_id'])]
class PestSighting extends Model
{
    public const PESTS = ['rodents' => 'Rats or mice', 'insects' => 'Insects', 'birds' => 'Birds', 'wasps' => 'Wasps or bees', 'other' => 'Something else'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'reported_by_id' => 'integer', 'resolved_by_id' => 'integer', 'pest_visit_id' => 'integer', 'resolved_at' => 'datetime'];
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
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    /**
     * @param  Builder<PestSighting>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function pestLabel(): string
    {
        return self::PESTS[$this->pest] ?? $this->pest;
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
