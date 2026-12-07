<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personal protective equipment handed to someone, and when it should be
 * replaced.
 */
#[Fillable(['user_id', 'kind', 'description', 'size', 'quantity', 'issued_on', 'replace_by', 'returned_on', 'note', 'issued_by_id'])]
class PpeIssue extends Model
{
    /**
     * Each kind and how many months it usually lasts, to suggest a replace-by date.
     *
     * @var array<string, array{label: string, months: int|null}>
     */
    public const KINDS = [
        'boots' => ['label' => 'Safety boots', 'months' => 12],
        'hi_vis' => ['label' => 'Hi-vis vest or jacket', 'months' => 12],
        'hard_hat' => ['label' => 'Hard hat', 'months' => 36],
        'glasses' => ['label' => 'Safety glasses', 'months' => 12],
        'gloves' => ['label' => 'Gloves', 'months' => 3],
        'ear' => ['label' => 'Ear defenders', 'months' => 24],
        'mask' => ['label' => 'Respirator or mask', 'months' => 12],
        'overalls' => ['label' => 'Overalls', 'months' => 12],
        'harness' => ['label' => 'Safety harness', 'months' => 60],
        'other' => ['label' => 'Other', 'months' => null],
    ];

    /** @var array<string, string> */
    public const TABS = ['due' => 'Due for replacement', 'current' => 'Issued', 'returned' => 'Returned'];

    public const DUE_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'issued_by_id' => 'integer', 'quantity' => 'integer', 'issued_on' => 'date', 'replace_by' => 'date', 'returned_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    /**
     * Still with the person and due for replacement within 30 days, or past it.
     *
     * @param  Builder<PpeIssue>  $query
     */
    public function scopeDueForReplacement(Builder $query): void
    {
        $query->whereNull('returned_on')->whereNotNull('replace_by')
            ->where('replace_by', '<', today()->addDays(self::DUE_SOON_DAYS + 1)->toDateString());
    }

    /**
     * @param  Builder<PpeIssue>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'due' => $query->dueForReplacement(),
            'current' => $query->whereNull('returned_on'),
            'returned' => $query->whereNotNull('returned_on'),
            default => null,
        };
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind]['label'] ?? $this->kind;
    }

    /**
     * "Safety boots (Dewalt Titanium) · size 9".
     */
    public function label(): string
    {
        return $this->kindLabel().($this->description ? " ({$this->description})" : '').($this->size ? " · size {$this->size}" : '').($this->quantity > 1 ? " × {$this->quantity}" : '');
    }

    /**
     * The usual replace-by date for a kind issued on a day, if it has one.
     */
    public static function suggestedReplaceBy(string $kind, CarbonInterface $issuedOn): ?CarbonInterface
    {
        $months = self::KINDS[$kind]['months'] ?? null;

        return $months === null ? null : $issuedOn->copy()->addMonthsNoOverflow($months);
    }

    /**
     * 'overdue', 'soon' or null while it is still with the person.
     */
    public function replacementState(): ?string
    {
        if ($this->returned_on !== null || $this->replace_by === null) {
            return null;
        }

        return match (true) {
            $this->replace_by->lt(today()) => 'overdue',
            $this->replace_by->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => null,
        };
    }
}
