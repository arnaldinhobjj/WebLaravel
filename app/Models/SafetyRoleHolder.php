<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who holds a safety role for a building.
 */
#[Fillable(['safety_role_id', 'user_id', 'building_id'])]
class SafetyRoleHolder extends Model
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
        return ['safety_role_id' => 'integer', 'user_id' => 'integer', 'building_id' => 'integer'];
    }

    /**
     * @return BelongsTo<SafetyRole, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(SafetyRole::class, 'safety_role_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}
