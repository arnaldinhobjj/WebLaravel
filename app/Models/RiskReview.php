<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone looked at a risk again and scored it.
 */
#[Fillable(['risk_id', 'user_id', 'likelihood', 'impact', 'note'])]
class RiskReview extends Model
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
        return ['risk_id' => 'integer', 'user_id' => 'integer', 'likelihood' => 'integer', 'impact' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function score(): int
    {
        return $this->likelihood * $this->impact;
    }
}
