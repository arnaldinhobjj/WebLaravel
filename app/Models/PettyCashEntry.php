<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line in a petty cash tin's ledger: money spent, a top-up, or a count of
 * the cash in the tin with how far it was from the expected balance.
 */
#[Fillable(['petty_cash_tin_id', 'kind', 'amount_cents', 'difference_cents', 'description', 'entry_on', 'user_id'])]
class PettyCashEntry extends Model
{
    /**
     * @var array<string, string>
     */
    public const KINDS = ['spend' => 'Spent', 'top_up' => 'Topped up', 'count' => 'Counted'];

    /** The most that can be paid out of petty cash at once, in pence; more goes through expenses or a purchase order. */
    public const MAX_SPEND_CENTS = 10000;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['petty_cash_tin_id' => 'integer', 'amount_cents' => 'integer', 'difference_cents' => 'integer', 'user_id' => 'integer', 'entry_on' => 'date'];
    }

    /**
     * @return BelongsTo<PettyCashTin, $this>
     */
    public function tin(): BelongsTo
    {
        return $this->belongsTo(PettyCashTin::class, 'petty_cash_tin_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
