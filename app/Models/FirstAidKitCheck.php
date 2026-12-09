<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check of a first aid kit: whether it was fully stocked, and what was
 * missing or restocked.
 */
#[Fillable(['first_aid_kit_id', 'checked_at', 'fully_stocked', 'note', 'user_id'])]
class FirstAidKitCheck extends Model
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
        return ['first_aid_kit_id' => 'integer', 'user_id' => 'integer', 'checked_at' => 'datetime', 'fully_stocked' => 'boolean'];
    }

    /**
     * @return BelongsTo<FirstAidKit, $this>
     */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(FirstAidKit::class, 'first_aid_kit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
