<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Gritting salt delivered to site.
 */
#[Fillable(['delivered_on', 'kg', 'supplier', 'user_id'])]
class SaltDelivery extends Model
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
        return ['delivered_on' => 'date', 'kg' => 'integer', 'user_id' => 'integer'];
    }
}
