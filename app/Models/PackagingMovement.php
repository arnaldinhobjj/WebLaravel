<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Returnable packaging received from, or sent back to, a supplier or
 * haulier.
 */
#[Fillable(['packaging_type_id', 'counterparty', 'direction', 'quantity', 'moved_on', 'reference', 'notes', 'recorded_by_id'])]
class PackagingMovement extends Model
{
    public const DIRECTIONS = ['in' => 'Received', 'out' => 'Sent back'];

    /** Days a balance can sit without any movement before it's flagged. */
    public const IDLE_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['packaging_type_id' => 'integer', 'recorded_by_id' => 'integer', 'quantity' => 'integer', 'moved_on' => 'date'];
    }

    /**
     * @return BelongsTo<PackagingType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(PackagingType::class, 'packaging_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    /**
     * What we hold of each counterparty's packaging (positive) or they hold
     * of ours (negative), per type, leaving out settled balances. Names
     * match whatever their case.
     *
     * @return Collection<int, array{counterparty: string, type: PackagingType, balance: int, last_moved_on: CarbonInterface, idle: bool, deposit_cents: int}>
     */
    public static function balances(): Collection
    {
        $types = PackagingType::all()->keyBy('id');

        return self::query()->orderBy('moved_on')->orderBy('id')->get()
            ->groupBy(fn (self $movement): string => mb_strtolower($movement->counterparty).'|'.$movement->packaging_type_id)
            ->map(function (Collection $movements) use ($types): array {
                $balance = (int) $movements->sum(fn (self $movement): int => $movement->direction === 'in' ? $movement->quantity : -$movement->quantity);
                $type = $types[$movements->first()->packaging_type_id];
                $lastMovedOn = $movements->max('moved_on');

                return [
                    'counterparty' => $movements->last()->counterparty,
                    'type' => $type,
                    'balance' => $balance,
                    'last_moved_on' => $lastMovedOn,
                    'idle' => $lastMovedOn->lt(today()->subDays(self::IDLE_DAYS)),
                    'deposit_cents' => abs($balance) * (int) $type->deposit_cents,
                ];
            })
            ->reject(fn (array $row): bool => $row['balance'] === 0)
            ->sortBy(fn (array $row): string => mb_strtolower($row['counterparty']).'|'.$row['type']->name)
            ->values();
    }
}
