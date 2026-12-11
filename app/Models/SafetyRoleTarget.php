<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * How many holders of a safety role a building needs.
 */
#[Fillable(['safety_role_id', 'building_id', 'needed'])]
class SafetyRoleTarget extends Model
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
        return ['safety_role_id' => 'integer', 'building_id' => 'integer', 'needed' => 'integer'];
    }
}
