<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a company card statement, explained by the holder and
 * approved or queried by finance.
 */
#[Fillable(['company_card_id', 'spent_on', 'merchant', 'amount_cents', 'purpose', 'category', 'status', 'query_note', 'explained_at', 'decided_by_id', 'decided_at', 'added_by_id'])]
class CardTransaction extends Model
{
    public const STATUSES = [
        'unexplained' => 'To explain',
        'explained' => 'To approve',
        'queried' => 'Queried',
        'approved' => 'Approved',
    ];

    public const TABS = ['unexplained' => 'To explain', 'explained' => 'To approve', 'queried' => 'Queried', 'approved' => 'Approved', 'all' => 'All'];

    /** Days a holder has to explain a line before they are reminded. */
    public const EXPLAIN_DAYS = 7;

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
            'company_card_id' => 'integer', 'amount_cents' => 'integer', 'decided_by_id' => 'integer', 'added_by_id' => 'integer',
            'spent_on' => 'date', 'explained_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CompanyCard, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(CompanyCard::class, 'company_card_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * Every line for those who manage cards, otherwise the lines on cards
     * they hold.
     *
     * @param  Builder<CardTransaction>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('card_transactions.manage')) {
            $query->whereHas('card', fn (Builder $cards) => $cards->where('holder_id', $user->id));
        }
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->card?->holder_id === $user->id || $user->hasPermission('card_transactions.manage');
    }

    /**
     * The holder explains a line until it is approved.
     */
    public function canBeExplainedBy(User $user): bool
    {
        return $this->status !== 'approved' && $this->card?->holder_id === $user->id;
    }

    /**
     * Finance decide on explained lines, but never on their own card.
     */
    public function canBeDecidedBy(User $user): bool
    {
        return $this->status === 'explained' && $user->hasPermission('card_transactions.manage') && $this->card?->holder_id !== $user->id;
    }

    /**
     * Not yet explained, EXPLAIN_DAYS after it was added.
     */
    public function isOverdue(): bool
    {
        return in_array($this->status, ['unexplained', 'queried'], true) && $this->created_at->lt(now()->subDays(self::EXPLAIN_DAYS));
    }

    public function amount(): string
    {
        return ($this->amount_cents < 0 ? '−' : '').PurchaseOrder::money(abs($this->amount_cents));
    }

    /**
     * What a line can be for: the expense categories other than mileage.
     *
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return array_diff_key(ExpenseClaim::CATEGORIES, ['mileage' => true]);
    }

    /**
     * Statement lines pasted one per line as "date, merchant, amount",
     * e.g. "03/12/2026, Screwfix Bath, 45.99"; refunds are negative.
     * Dates may be 2026-12-03, 03/12/2026 or 03/12/26.
     *
     * @return array{lines: list<array{spent_on: string, merchant: string, amount_cents: int}>, errors: list<string>}
     */
    public static function parseStatement(string $text): array
    {
        $lines = [];
        $errors = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $number => $row) {
            if (trim($row) === '') {
                continue;
            }
            $where = 'Line '.($number + 1);
            $fields = array_map('trim', explode(',', $row));
            if (count($fields) < 3) {
                $errors[] = "{$where}: give the date, who was paid and the amount, separated by commas.";

                continue;
            }
            $date = array_shift($fields);
            $amount = array_pop($fields);
            // Amounts written with a thousands comma, e.g. "1,250.00", arrive split.
            if (preg_match('/^\d{3}(\.\d{1,2})?$/', $amount) && count($fields) > 1 && preg_match('/^-?£?\d{1,3}$/u', end($fields))) {
                $amount = array_pop($fields).$amount;
            }
            $merchant = trim(implode(', ', $fields));

            $spentOn = null;
            foreach (['!Y-m-d', '!d/m/Y', '!d/m/y'] as $format) {
                $parsed = CarbonImmutable::canBeCreatedFromFormat($date, $format) ? CarbonImmutable::createFromFormat($format, $date) : null;
                if ($parsed !== null && $parsed->format(ltrim($format, '!')) === $date) {
                    $spentOn = $parsed;
                    break;
                }
            }
            $amount = str_replace(['£', ' '], '', $amount);
            $negative = str_starts_with($amount, '-');
            $amount = ltrim($amount, '-');

            if ($spentOn === null) {
                $errors[] = "{$where}: “{$date}” isn’t a date such as 03/12/2026.";
            } elseif ($spentOn->isFuture() || $spentOn->lt(today()->subYear())) {
                $errors[] = "{$where}: the date should be within the last year.";
            } elseif ($merchant === '' || mb_strlen($merchant) > 120) {
                $errors[] = "{$where}: say who was paid, in up to 120 characters.";
            } elseif (! preg_match(PurchaseOrder::PRICE_PATTERN, $amount) || PurchaseOrder::parseCents($amount) === 0) {
                $errors[] = "{$where}: “{$amount}” isn’t an amount such as 45.99.";
            } else {
                $cents = PurchaseOrder::parseCents($amount);
                $lines[] = ['spent_on' => $spentOn->toDateString(), 'merchant' => $merchant, 'amount_cents' => $negative ? -$cents : $cents];
            }
        }

        return ['lines' => $lines, 'errors' => $errors];
    }
}
