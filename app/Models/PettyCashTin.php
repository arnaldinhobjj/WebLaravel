<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A petty cash tin. Its balance is what was put in (the opening float and
 * top-ups) less what was spent; cash counts are checked against it.
 */
#[Fillable(['name', 'float_cents', 'holder_id'])]
class PettyCashTin extends Model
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
        return ['float_cents' => 'integer', 'holder_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /**
     * @return HasMany<PettyCashEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(PettyCashEntry::class);
    }

    /**
     * Cash that should be in the tin, in pence: money put in, less money
     * spent, adjusted by whatever each count found over or short.
     */
    public function balanceCents(): int
    {
        $sums = $this->entries()->selectRaw('kind, sum(amount_cents) as total, sum(difference_cents) as difference')->groupBy('kind')->get()->keyBy('kind');

        return (int) ($sums['top_up']->total ?? 0) - (int) ($sums['spend']->total ?? 0) + (int) ($sums['count']->difference ?? 0);
    }

    /**
     * How an entry changes the balance, in pence.
     */
    public static function effectOf(PettyCashEntry $entry): int
    {
        return match ($entry->kind) {
            'top_up' => $entry->amount_cents,
            'spend' => -$entry->amount_cents,
            default => (int) $entry->difference_cents,
        };
    }

    /**
     * The latest cash count, if any.
     */
    public function lastCount(): ?PettyCashEntry
    {
        return $this->entries()->where('kind', 'count')->latest('entry_on')->latest('id')->first();
    }
}
