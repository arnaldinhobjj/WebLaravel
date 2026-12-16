<?php

namespace App\Models;

use App\Support\CustomFields;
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
     * Before it's gone for good, what was filled in for the record's
     * custom fields goes too, as nothing can bring the record back now.
     */
    protected function pruning(): void
    {
        $area = collect(CustomFields::AREAS)->search(fn (array $details): bool => $details['model'] === $this->model);
        if ($area !== false) {
            CustomFieldValue::whereIn('custom_field_id', CustomField::where('area', $area)->select('id'))->where('record_id', $this->record_key)->delete();
        }
    }

    /** Deletes it for good, from the bin page. */
    public function forget(): void
    {
        $this->pruning();
        $this->delete();
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
