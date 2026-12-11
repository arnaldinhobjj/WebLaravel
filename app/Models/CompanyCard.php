<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company credit card and who holds it.
 */
#[Fillable(['holder_id', 'name', 'last_four', 'monthly_limit_cents', 'is_active'])]
class CompanyCard extends Model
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
        return ['holder_id' => 'integer', 'monthly_limit_cents' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /**
     * @return HasMany<CardTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(CardTransaction::class);
    }

    /**
     * "Visa ·· 4421".
     */
    public function label(): string
    {
        return "{$this->name} ·· {$this->last_four}";
    }
}
