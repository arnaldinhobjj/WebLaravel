<?php

namespace App\Models;

use Database\Factories\SavedTicketViewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ticket list someone saved: a name and the list's filters, tab and sort.
 */
class SavedTicketView extends Model
{
    /** @use HasFactory<SavedTicketViewFactory> */
    use HasFactory;

    /** How many views one person can save. */
    public const MAX_PER_PERSON = 20;

    protected $fillable = ['name', 'filters'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The ticket list with this view's filters. */
    public function url(): string
    {
        return route('tickets.index', $this->filters ?? []);
    }

    /**
     * Whether the list now showing has exactly this view's filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function matches(array $filters): bool
    {
        $normalize = fn (array $values): array => collect($values)->filter(fn ($value) => $value !== null && $value !== '')->map(fn ($value) => (string) $value)->sortKeys()->all();

        return $normalize($this->filters ?? []) === $normalize($filters);
    }
}
