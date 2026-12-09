<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sign-off: an area was cleaned, by whom and when.
 */
#[Fillable(['cleaning_area_id', 'cleaned_at', 'user_id', 'note'])]
class CleaningLog extends Model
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
        return ['cleaning_area_id' => 'integer', 'user_id' => 'integer', 'cleaned_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<CleaningArea, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(CleaningArea::class, 'cleaning_area_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
