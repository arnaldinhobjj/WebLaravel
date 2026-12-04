<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place on a patrol route to visit and check, such as "North gate".
 */
#[Fillable(['name', 'position'])]
class PatrolCheckpoint extends Model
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
        return ['patrol_route_id' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<PatrolRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(PatrolRoute::class, 'patrol_route_id');
    }
}
