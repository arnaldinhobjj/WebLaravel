<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One point on a lock-up check, as it was named then, and whether it was secure.
 */
#[Fillable(['lockup_check_id', 'point', 'is_secure', 'note'])]
class LockupCheckItem extends Model
{
    public $timestamps = false;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lockup_check_id' => 'integer', 'is_secure' => 'boolean'];
    }
}
