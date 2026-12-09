<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One locker in a bank, free, held by a person, or out of order.
 */
#[Fillable(['locker_bank_id', 'number', 'user_id', 'assigned_on', 'out_of_order', 'note'])]
class Locker extends Model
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
        return ['locker_bank_id' => 'integer', 'number' => 'integer', 'user_id' => 'integer', 'assigned_on' => 'date', 'out_of_order' => 'boolean'];
    }

    /**
     * @return BelongsTo<LockerBank, $this>
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(LockerBank::class, 'locker_bank_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * "B-12".
     */
    public function label(): string
    {
        return ($this->bank?->prefix ? $this->bank->prefix.'-' : '').$this->number;
    }

    public function isFree(): bool
    {
        return $this->user_id === null && ! $this->out_of_order;
    }
}
