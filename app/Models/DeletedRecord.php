<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A record in the recycle bin: what was deleted, by whom, and a copy of
 * its rows (and the rows deleted along with it) to put back.
 */
#[Fillable(['model', 'record_key', 'label', 'snapshot', 'is_complete', 'deleted_by_id'])]
class DeletedRecord extends Model
{
    use Prunable;

    /** Days a deleted record can be restored. */
    public const KEEP_DAYS = 30;

    public const UPDATED_AT = null;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'is_complete' => 'boolean', 'deleted_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_id');
    }

    /** The kind of record, like "Purchase order". */
    public function typeLabel(): string
    {
        return Str::ucfirst(Str::lower(Str::headline(class_basename($this->model))));
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
