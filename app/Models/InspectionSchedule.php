<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An inspection that comes round every so often: a checklist, a place, who
 * does it, and when it's next due.
 */
#[Fillable(['inspection_template_id', 'building_id', 'location', 'assignee_id', 'interval', 'unit', 'next_due_on'])]
class InspectionSchedule extends Model
{
    /** @var array<string, string> */
    public const UNITS = ['day' => 'days', 'week' => 'weeks', 'month' => 'months', 'year' => 'years'];

    /** Due within this many days counts as "due soon". */
    public const DUE_SOON_DAYS = 7;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['inspection_template_id' => 'integer', 'building_id' => 'integer', 'assignee_id' => 'integer', 'interval' => 'integer', 'next_due_on' => 'date'];
    }

    /**
     * @return BelongsTo<InspectionTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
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
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    public function frequencyLabel(): string
    {
        return $this->interval === 1 ? 'Every '.$this->unit : "Every {$this->interval} ".self::UNITS[$this->unit];
    }

    public function after(Carbon $date): Carbon
    {
        return match ($this->unit) {
            'day' => $date->copy()->addDays($this->interval),
            'week' => $date->copy()->addWeeks($this->interval),
            'month' => $date->copy()->addMonthsNoOverflow($this->interval),
            default => $date->copy()->addYearsNoOverflow($this->interval),
        };
    }

    /**
     * overdue, soon or later.
     */
    public function state(): string
    {
        return match (true) {
            $this->next_due_on->lt(today()) => 'overdue',
            $this->next_due_on->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => 'later',
        };
    }

    /**
     * Moves the due date on after an inspection due on $dueOn was finished:
     * one round from that due date, then on until it's after today.
     */
    public function moveOnFrom(Carbon $dueOn): void
    {
        if ($dueOn->lt($this->next_due_on)) {
            return;
        }
        $next = $this->after($dueOn);
        while ($next->lte(today())) {
            $next = $this->after($next);
        }
        $this->update(['next_due_on' => $next]);
    }

    /**
     * The days this schedule falls due between two dates, from its next due date on.
     *
     * @return list<Carbon>
     */
    public function dueDatesBetween(Carbon $from, Carbon $to): array
    {
        $dates = [];
        for ($date = $this->next_due_on->copy(); $date->lte($to) && count($dates) < 400; $date = $this->after($date)) {
            if ($date->gte($from)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }
}
