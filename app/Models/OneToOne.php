<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-to-one or yearly appraisal between a manager and someone who
 * reports to them. The manager writes up the meeting; the person can add
 * their own notes.
 */
#[Fillable(['user_id', 'manager_id', 'kind', 'held_on', 'rating', 'manager_notes', 'report_notes', 'report_notes_at', 'next_on'])]
class OneToOne extends Model
{
    /** @var array<string, string> */
    public const KINDS = ['one_to_one' => 'One-to-one', 'appraisal' => 'Appraisal'];

    /** @var array<string, string> */
    public const RATINGS = [
        'exceeding' => 'Exceeding expectations',
        'meeting' => 'Meeting expectations',
        'developing' => 'Still developing',
        'below' => 'Below expectations',
    ];

    /** Months between appraisals, counted from the last one or from their start date. */
    public const APPRAISAL_MONTHS = 12;

    /** Days before an appraisal is due that it shows as due. */
    public const APPRAISAL_DUE_SOON_DAYS = 30;

    /** Default gap until the next one-to-one, in weeks. */
    public const NEXT_WEEKS = 4;

    protected $table = 'one_to_ones';

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'manager_id' => 'integer', 'held_on' => 'date', 'next_on' => 'date', 'report_notes_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * When their next appraisal is due: a year after the last one, or a
     * year after they started. Null when neither is known.
     */
    public static function appraisalDueOn(User $person): ?CarbonInterface
    {
        $from = $person->lastAppraisal?->held_on ?? $person->started_on;

        return $from?->copy()->addMonthsNoOverflow(self::APPRAISAL_MONTHS);
    }

    /**
     * overdue, due (within APPRAISAL_DUE_SOON_DAYS), ok or unknown.
     */
    public static function appraisalStatus(User $person): string
    {
        $dueOn = self::appraisalDueOn($person);

        return match (true) {
            $dueOn === null => 'unknown',
            $dueOn->lt(today()) => 'overdue',
            $dueOn->lte(today()->addDays(self::APPRAISAL_DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * overdue (the next one-to-one agreed last time has passed), ok, or
     * none when they have never had one.
     */
    public static function oneToOneStatus(User $person): string
    {
        $next = $person->lastOneToOne?->next_on;

        return match (true) {
            $person->lastOneToOne === null => 'none',
            $next !== null && $next->lt(today()) => 'overdue',
            default => 'ok',
        };
    }

    /**
     * Their own page is open to the person, their manager and HR.
     */
    public static function personIsVisibleTo(User $person, User $viewer): bool
    {
        return $viewer->can('appraisals.view_all') || $person->id === $viewer->id || $person->manager_id === $viewer->id;
    }

    /**
     * Their manager or HR can write up a meeting with them; nobody records
     * their own.
     */
    public static function mayBeRecordedFor(User $person, User $viewer): bool
    {
        return $person->id !== $viewer->id && $viewer->can('appraisals.edit')
            && ($viewer->can('appraisals.view_all') || $person->manager_id === $viewer->id);
    }
}
