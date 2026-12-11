<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

/**
 * A concern raised in confidence. Acknowledged within
 * ACKNOWLEDGE_WITHIN_DAYS, with feedback within FEEDBACK_WITHIN_MONTHS of
 * that. An anonymous report has no reporter: whoever holds its reference
 * and access code can follow it up.
 */
#[Fillable(['reference', 'category', 'summary', 'details', 'reporter_id', 'anonymous', 'access_code_hash', 'status', 'acknowledged_at', 'handler_id', 'outcome', 'closed_at'])]
#[Hidden(['access_code_hash'])]
class WhistleblowingReport extends Model
{
    public const CATEGORIES = [
        'fraud' => 'Fraud or theft',
        'bribery' => 'Bribery or corruption',
        'safety' => 'Danger to health or safety',
        'environment' => 'Damage to the environment',
        'law' => 'Breaking the law',
        'cover_up' => 'Covering any of these up',
        'other' => 'Something else',
    ];

    public const STATUSES = ['received' => 'Received', 'investigating' => 'Being looked into', 'closed' => 'Closed'];

    public const ACKNOWLEDGE_WITHIN_DAYS = 7;

    public const FEEDBACK_WITHIN_MONTHS = 3;

    /** Letters and digits that can't be mistaken for each other. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Where in the session the anonymous reports this browser may follow up are kept. */
    public const SESSION_KEY = 'whistleblowing.reports';

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reporter_id' => 'integer', 'handler_id' => 'integer', 'anonymous' => 'boolean', 'acknowledged_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_id');
    }

    /**
     * @return HasMany<WhistleblowingMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(WhistleblowingMessage::class);
    }

    public static function newReference(): string
    {
        do {
            $reference = 'WB-'.self::randomCode(6);
        } while (self::where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * A code for an anonymous reporter, in groups of four.
     */
    public static function newAccessCode(): string
    {
        return implode('-', str_split(self::randomCode(16), 4));
    }

    public static function normaliseCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($code)) ?? '';
    }

    /**
     * Finds the report the reference and code open. Checks a hash even
     * when the reference is unknown, so the answer takes as long either way.
     */
    public static function openedBy(string $reference, string $code): ?self
    {
        $report = self::where('reference', mb_strtoupper(trim($reference)))->where('anonymous', true)->first();
        $matches = Hash::check(self::normaliseCode($code), $report?->access_code_hash ?? Hash::make('not-a-code'));

        return $report && $matches ? $report : null;
    }

    private static function randomCode(int $length): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * Handlers see every report; a named reporter sees their own; an
     * anonymous one can be seen from the browser session that holds its
     * code.
     */
    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('whistleblowing.manage') || $this->wasRaisedBy($user);
    }

    /**
     * Whether the user raised it: a named report is theirs, an anonymous one
     * is whoever opened it in this browser session with its code. A handler
     * who raises a concern anonymously stays the reporter here, so they never
     * act on it, or appear in it, as themselves.
     */
    public function wasRaisedBy(User $user): bool
    {
        if ($this->anonymous) {
            return in_array($this->id, (array) session(self::SESSION_KEY, []), true);
        }

        return $this->reporter_id === $user->id;
    }

    /**
     * Whether the user is reading as the person who raised it rather than
     * as a handler.
     */
    public function isReporterView(User $user): bool
    {
        return ! $user->hasPermission('whistleblowing.manage') || $this->wasRaisedBy($user);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function acknowledgeBy(): CarbonInterface
    {
        return $this->created_at->copy()->addDays(self::ACKNOWLEDGE_WITHIN_DAYS);
    }

    public function isAcknowledgementLate(): bool
    {
        return $this->acknowledged_at === null && ! $this->isClosed() && $this->acknowledgeBy()->isPast();
    }

    /**
     * Three months from acknowledging it, or from when it should have been
     * acknowledged.
     */
    public function feedbackBy(): CarbonInterface
    {
        return ($this->acknowledged_at ?? $this->acknowledgeBy())->copy()->addMonthsNoOverflow(self::FEEDBACK_WITHIN_MONTHS);
    }

    public function isFeedbackLate(): bool
    {
        return ! $this->isClosed() && $this->feedbackBy()->isPast();
    }
}
