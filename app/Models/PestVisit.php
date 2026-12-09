<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A visit from the pest control contractor.
 */
#[Fillable(['visited_on', 'contractor', 'findings', 'next_visit_on', 'user_id'])]
class PestVisit extends Model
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
        return ['visited_on' => 'date', 'next_visit_on' => 'date', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PestSighting, $this>
     */
    public function sightings(): HasMany
    {
        return $this->hasMany(PestSighting::class);
    }

    /**
     * The next visit booked at the most recent visit, if any.
     */
    public static function nextDueOn(): ?CarbonInterface
    {
        return self::query()->orderByDesc('visited_on')->orderByDesc('id')->first()?->next_visit_on;
    }
}
