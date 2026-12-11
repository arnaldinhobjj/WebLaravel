<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of returnable packaging, e.g. a CHEP pallet or a roll cage, with
 * the deposit charged if it isn't returned.
 */
#[Fillable(['name', 'deposit_cents', 'is_active'])]
class PackagingType extends Model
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
        return ['deposit_cents' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<PackagingMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(PackagingMovement::class);
    }
}
