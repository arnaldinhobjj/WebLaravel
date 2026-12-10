<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A temperature read off a fridge, whether it was in the fridge's range at
 * the time, and what was done if not.
 */
#[Fillable(['fridge_id', 'taken_at', 'temperature_c', 'in_range', 'action', 'user_id'])]
class FridgeReading extends Model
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
        return ['fridge_id' => 'integer', 'user_id' => 'integer', 'taken_at' => 'datetime', 'temperature_c' => 'float', 'in_range' => 'boolean'];
    }

    /**
     * @return BelongsTo<Fridge, $this>
     */
    public function fridge(): BelongsTo
    {
        return $this->belongsTo(Fridge::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
