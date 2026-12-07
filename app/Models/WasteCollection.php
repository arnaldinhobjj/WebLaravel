<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One collection of waste from site, by stream and weight.
 */
#[Fillable(['collected_on', 'stream', 'weight_kg', 'contractor', 'transfer_note', 'building_id', 'note', 'user_id'])]
class WasteCollection extends Model
{
    /** @var array<string, string> */
    public const STREAMS = [
        'general' => 'General waste',
        'mixed' => 'Mixed recycling',
        'cardboard' => 'Cardboard and paper',
        'metal' => 'Scrap metal',
        'wood' => 'Wood',
        'glass' => 'Glass',
        'food' => 'Food',
        'electrical' => 'Electrical (WEEE)',
        'hazardous' => 'Hazardous',
    ];

    /**
     * Streams that don't count towards the recycling rate.
     *
     * @var list<string>
     */
    public const NOT_RECYCLED = ['general', 'hazardous'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['collected_on' => 'date', 'weight_kg' => 'float', 'building_id' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function streamLabel(): string
    {
        return self::STREAMS[$this->stream] ?? $this->stream;
    }

    public static function isRecycled(string $stream): bool
    {
        return ! in_array($stream, self::NOT_RECYCLED, true);
    }

    /**
     * Kilograms by stream for each month of the collections given, with the
     * total and the share recycled.
     *
     * @param  Collection<int, WasteCollection>  $collections
     * @return array<int, array{streams: array<string, float>, total: float, recycled: float, rate: float|null}>
     */
    public static function monthlyTotals(Collection $collections): array
    {
        $months = [];
        foreach (range(1, 12) as $month) {
            $inMonth = $collections->filter(fn (WasteCollection $collection): bool => $collection->collected_on->month === $month);
            $months[$month] = self::totals($inMonth);
        }

        return $months;
    }

    /**
     * @param  Collection<int, WasteCollection>  $collections
     * @return array{streams: array<string, float>, total: float, recycled: float, rate: float|null}
     */
    public static function totals(Collection $collections): array
    {
        $streams = array_map(fn (string $stream): float => round($collections->where('stream', $stream)->sum('weight_kg'), 1), array_combine(array_keys(self::STREAMS), array_keys(self::STREAMS)));
        $total = round(array_sum($streams), 1);
        $recycled = round(array_sum(array_filter($streams, fn (string $stream): bool => self::isRecycled($stream), ARRAY_FILTER_USE_KEY)), 1);

        return ['streams' => $streams, 'total' => $total, 'recycled' => $recycled, 'rate' => $total > 0 ? round($recycled / $total * 100, 1) : null];
    }
}
