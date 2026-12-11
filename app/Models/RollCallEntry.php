<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person on a roll call: safe at the assembly point, known not to be
 * on site, or (with no status) not accounted for yet.
 */
#[Fillable(['roll_call_id', 'kind', 'user_id', 'name', 'detail', 'status', 'marked_at', 'marked_by_id'])]
class RollCallEntry extends Model
{
    public $timestamps = false;

    public const KINDS = ['visitor' => 'Visitors', 'contractor' => 'Contractors', 'staff' => 'Staff', 'other' => 'Added at the assembly point'];

    public const STATUSES = ['safe' => 'Safe', 'absent' => 'Not on site'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['roll_call_id' => 'integer', 'user_id' => 'integer', 'marked_by_id' => 'integer', 'marked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by_id');
    }
}
