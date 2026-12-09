<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Database\Factories\LeaveRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Days off someone asks for. Someone who approves leave (never for
 * themselves) approves or declines it; the person can cancel it until
 * it starts.
 */
#[Fillable(['user_id', 'type', 'starts_on', 'ends_on', 'days', 'reason', 'status', 'decided_by_id', 'decided_at', 'decision_note'])]
class LeaveRequest extends Model
{
    /** @use HasFactory<LeaveRequestFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const TYPES = ['annual' => 'Annual leave', 'sick' => 'Sick', 'unpaid' => 'Unpaid', 'other' => 'Other'];

    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    /** @var array<string, string> */
    public const TABS = ['mine' => 'Mine', 'approve' => 'To approve', 'away' => 'Who’s away', 'all' => 'All'];

    /** Working days of annual leave a year. */
    public const ANNUAL_ALLOWANCE = 25;

    /** The longest request, in calendar days. */
    public const MAX_SPAN_DAYS = 60;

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
            'user_id' => 'integer',
            'decided_by_id' => 'integer',
            'days' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'decided_at' => 'datetime',
        ];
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
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * Requests waiting for a decision that aren't the person's own.
     *
     * @param  Builder<LeaveRequest>  $query
     */
    public function scopeAwaiting(Builder $query, User $approver): void
    {
        $query->where('status', 'pending')->where('user_id', '!=', $approver->id);
    }

    /**
     * @return HasOne<ReturnToWorkInterview, $this>
     */
    public function returnToWorkInterview(): HasOne
    {
        return $this->hasOne(ReturnToWorkInterview::class);
    }

    /**
     * Approved sick leave that has ended, recently, with no return-to-work
     * interview yet.
     *
     * @param  Builder<LeaveRequest>  $query
     */
    public function scopeAwaitingReturnToWork(Builder $query): void
    {
        $query->where('type', 'sick')->where('status', 'approved')
            ->where('ends_on', '<', today()->toDateString())
            ->where('ends_on', '>=', today()->subDays(ReturnToWorkInterview::DUE_WITHIN_DAYS)->toDateString())
            ->whereDoesntHave('returnToWorkInterview');
    }

    /**
     * Approved leave that touches the given days.
     *
     * @param  Builder<LeaveRequest>  $query
     */
    public function scopeApprovedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('status', 'approved')->where('starts_on', '<', $to->copy()->addDay()->toDateString())->where('ends_on', '>=', $from->toDateString());
    }

    /**
     * Monday to Friday between two dates, both included.
     */
    public static function workingDays(CarbonInterface $from, CarbonInterface $to): int
    {
        return collect(CarbonPeriod::create($from, $to))->reject(fn (CarbonInterface $day): bool => $day->isWeekend())->count();
    }

    /**
     * Working days of annual leave the person has approved or waiting that
     * fall in a year. Leave over New Year counts towards each year it touches.
     */
    public static function annualDaysTaken(User $person, int $year, ?int $except = null): int
    {
        $yearStart = CarbonImmutable::create($year)->startOfYear();

        return (int) self::where('user_id', $person->id)->where('type', 'annual')->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<', $yearStart->addYear()->toDateString())->where('ends_on', '>=', $yearStart->toDateString())
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->get(['starts_on', 'ends_on'])
            ->sum(fn (LeaveRequest $leave): int => self::workingDaysInYear($leave->starts_on, $leave->ends_on, $year));
    }

    /**
     * Everyone's annual leave and sick days in a year, in working days:
     * approved annual leave, annual leave waiting, what is left of the
     * allowance, and approved sick days.
     *
     * @return Collection<int, array{user: User, taken: int, waiting: int, left: int, sick: int}>
     */
    public static function balances(int $year): Collection
    {
        $yearStart = CarbonImmutable::create($year)->startOfYear();
        $byPerson = self::whereIn('type', ['annual', 'sick'])->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<', $yearStart->addYear()->toDateString())->where('ends_on', '>=', $yearStart->toDateString())
            ->get(['user_id', 'type', 'status', 'starts_on', 'ends_on'])
            ->groupBy('user_id');

        return User::orderBy('name')->get()->map(function (User $person) use ($byPerson, $year): array {
            $leave = $byPerson->get($person->id, collect());
            $days = fn (string $type, string $status): int => $leave->where('type', $type)->where('status', $status)
                ->sum(fn (LeaveRequest $request): int => self::workingDaysInYear($request->starts_on, $request->ends_on, $year));
            $taken = $days('annual', 'approved');
            $waiting = $days('annual', 'pending');

            return ['user' => $person, 'taken' => $taken, 'waiting' => $waiting, 'left' => self::ANNUAL_ALLOWANCE - $taken - $waiting, 'sick' => $days('sick', 'approved')];
        });
    }

    /**
     * Monday to Friday between two dates that fall in the given year.
     */
    public static function workingDaysInYear(CarbonInterface $from, CarbonInterface $to, int $year): int
    {
        $yearStart = CarbonImmutable::create($year)->startOfYear();
        $yearEnd = $yearStart->endOfYear()->startOfDay();
        $start = CarbonImmutable::parse($from)->max($yearStart);
        $end = CarbonImmutable::parse($to)->startOfDay()->min($yearEnd);

        return $start->gt($end) ? 0 : self::workingDays($start, $end);
    }

    /**
     * The person's shifts during the leave, which someone has to cover.
     *
     * @return Collection<int, Shift>
     */
    public function clashingShifts(): Collection
    {
        return Shift::where('user_id', $this->user_id)
            ->where('starts_at', '<', CarbonImmutable::parse($this->ends_on)->addDay()->startOfDay())
            ->where('ends_at', '>', CarbonImmutable::parse($this->starts_on)->startOfDay())
            ->orderBy('starts_at')->get();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function canBeDecidedBy(User $person): bool
    {
        return $this->status === 'pending' && $this->user_id !== $person->id && $person->hasPermission('leave.approve');
    }

    /**
     * The person cancels while it waits, or before an approved leave starts.
     */
    public function canBeCancelledBy(User $person): bool
    {
        return $this->user_id === $person->id && ($this->status === 'pending' || ($this->status === 'approved' && $this->starts_on->gt(today())));
    }

    /**
     * "Mon 7 Dec" or "Mon 7 – Fri 11 Dec 2026".
     */
    public function period(): string
    {
        if ($this->starts_on->eq($this->ends_on)) {
            return $this->starts_on->format('D j M Y');
        }

        $from = match (true) {
            $this->starts_on->isSameMonth($this->ends_on) => 'D j',
            $this->starts_on->isSameYear($this->ends_on) => 'D j M',
            default => 'D j M Y',
        };

        return $this->starts_on->format($from).' – '.$this->ends_on->format('D j M Y');
    }
}
