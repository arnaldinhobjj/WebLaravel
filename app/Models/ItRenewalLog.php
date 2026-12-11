<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One renewal of a domain or certificate: when, and the expiry it moved
 * from and to.
 */
#[Fillable(['it_renewal_id', 'renewed_on', 'previous_expires_on', 'expires_on', 'note', 'renewed_by_id'])]
class ItRenewalLog extends Model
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
        return ['it_renewal_id' => 'integer', 'renewed_by_id' => 'integer', 'renewed_on' => 'date', 'previous_expires_on' => 'date', 'expires_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function renewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'renewed_by_id');
    }
}
