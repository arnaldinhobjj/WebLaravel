<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LostItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something found on site. It is held until its owner collects it, and can
 * be disposed of once it has been held longer than the hold period.
 */
#[Fillable(['description', 'category', 'building_id', 'found_where', 'found_at', 'logged_by_id', 'kept_in', 'status', 'returned_to', 'outcome_note', 'closed_by_id', 'closed_at'])]
class LostItem extends Model
{
    /** @use HasFactory<LostItemFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const CATEGORIES = ['bag' => 'Bag', 'electronics' => 'Phone or electronics', 'keys' => 'Keys or badge', 'clothing' => 'Clothing', 'documents' => 'Wallet or documents', 'other' => 'Other'];

    /** @var array<string, string> */
    public const STATUSES = ['held' => 'Held', 'returned' => 'Returned', 'disposed' => 'Disposed of'];

    /** @var array<string, string> */
    public const TABS = ['held' => 'Held', 'overdue' => 'Past hold', 'returned' => 'Returned', 'disposed' => 'Disposed of', 'all' => 'All'];

    /** How long found things are kept before they may be disposed of. */
    public const HOLD_DAYS = 90;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'logged_by_id' => 'integer', 'closed_by_id' => 'integer', 'found_at' => 'datetime', 'closed_at' => 'datetime'];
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
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * @param  Builder<LostItem>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'overdue' => $query->where('status', 'held')->where('found_at', '<', today()->subDays(self::HOLD_DAYS)),
            'returned', 'disposed' => $query->where('status', $tab),
            'all' => null,
            default => $query->where('status', 'held'),
        };
    }

    /**
     * "LP-0042", the number written on the bag tag.
     */
    public function reference(): string
    {
        return 'LP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function holdEndsOn(): CarbonInterface
    {
        return $this->found_at->copy()->startOfDay()->addDays(self::HOLD_DAYS);
    }

    public function isPastHold(): bool
    {
        return $this->status === 'held' && $this->holdEndsOn()->lte(today());
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Where it was found, such as "Building C (BC) · Canteen".
     */
    public function place(): string
    {
        return collect([$this->building?->label(), $this->found_where])->filter()->implode(' · ') ?: '—';
    }
}
