<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A leaver's exit interview: why they're going, whether they'd come back
 * and anything else they want to say. Seen by HR only.
 */
#[Fillable(['leaver_checklist_id', 'held_on', 'held_by_id', 'reasons', 'would_return', 'comments'])]
class ExitInterview extends Model
{
    /** @var array<string, string> */
    public const REASONS = [
        'pay' => 'Pay or benefits',
        'progression' => 'No room to progress',
        'manager' => 'Their manager',
        'workload' => 'Workload or stress',
        'hours' => 'Hours or shift pattern',
        'commute' => 'Commute',
        'relocation' => 'Moving away',
        'career_change' => 'Changing career',
        'study' => 'Going into study',
        'retirement' => 'Retirement',
        'personal' => 'Personal or family reasons',
        'end_of_contract' => 'End of contract',
        'other' => 'Something else',
    ];

    /** @var array<string, string> */
    public const WOULD_RETURN = ['yes' => 'Yes', 'maybe' => 'Maybe', 'no' => 'No'];

    /** How far back the reasons summary looks, in months. */
    public const SUMMARY_MONTHS = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['leaver_checklist_id' => 'integer', 'held_on' => 'date', 'held_by_id' => 'integer', 'reasons' => 'array'];
    }

    /**
     * @return BelongsTo<LeaverChecklist, $this>
     */
    public function checklist(): BelongsTo
    {
        return $this->belongsTo(LeaverChecklist::class, 'leaver_checklist_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by_id');
    }

    /**
     * How often each reason came up, and whether people would come back,
     * across the interviews held in the last SUMMARY_MONTHS.
     *
     * @return array{interviews: int, reasons: Collection<string, int>, would_return: Collection<string, int>}
     */
    public static function summary(): array
    {
        $interviews = self::where('held_on', '>=', today()->subMonthsNoOverflow(self::SUMMARY_MONTHS))->get(['reasons', 'would_return']);

        return [
            'interviews' => $interviews->count(),
            'reasons' => $interviews->flatMap(fn (self $interview): array => $interview->reasons ?? [])->countBy()->sortDesc(),
            'would_return' => $interviews->countBy('would_return'),
        ];
    }
}
