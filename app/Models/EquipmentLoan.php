<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Equipment lent to someone: who has it, why, until when, and when it came back.
 */
#[Fillable(['equipment_id', 'user_id', 'lent_by_id', 'purpose', 'due_back_on', 'returned_at', 'returned_to_id', 'return_note'])]
class EquipmentLoan extends Model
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
        return [
            'equipment_id' => 'integer',
            'user_id' => 'integer',
            'lent_by_id' => 'integer',
            'returned_to_id' => 'integer',
            'due_back_on' => 'date',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lent_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_to_id');
    }

    /**
     * @param  Builder<EquipmentLoan>  $query
     */
    public function scopeOut(Builder $query): void
    {
        $query->whereNull('returned_at');
    }

    /**
     * @param  Builder<EquipmentLoan>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->out()->whereNotNull('due_back_on')->where('due_back_on', '<', today());
    }

    public function isOut(): bool
    {
        return $this->returned_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOut() && $this->due_back_on !== null && $this->due_back_on->lt(today());
    }
}
