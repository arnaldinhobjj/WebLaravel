<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone saying, on a day, that their declarations of interest are up to
 * date, or that they have nothing to declare.
 */
#[Fillable(['user_id', 'confirmed_on', 'nothing_to_declare'])]
class InterestConfirmation extends Model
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
        return ['user_id' => 'integer', 'confirmed_on' => 'date', 'nothing_to_declare' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Confirmed within the last CONFIRM_EVERY_DAYS.
     */
    public function isInDate(): bool
    {
        return $this->confirmed_on->gt(today()->subDays(InterestDeclaration::CONFIRM_EVERY_DAYS));
    }
}
