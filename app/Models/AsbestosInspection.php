<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A look at an asbestos-containing material: the condition it was found in.
 */
#[Fillable(['asbestos_item_id', 'inspected_on', 'condition', 'inspected_by', 'note', 'user_id'])]
class AsbestosInspection extends Model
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
        return ['asbestos_item_id' => 'integer', 'user_id' => 'integer', 'inspected_on' => 'date'];
    }

    /**
     * @return BelongsTo<AsbestosItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(AsbestosItem::class, 'asbestos_item_id');
    }
}
