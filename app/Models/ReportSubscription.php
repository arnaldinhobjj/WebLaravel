<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A report someone has asked to be emailed as a PDF, on Mondays or on the
 * first of the month.
 */
#[Fillable(['user_id', 'report', 'frequency', 'last_sent_on'])]
class ReportSubscription extends Model
{
    /** @var array<string, string> */
    public const FREQUENCIES = ['weekly' => 'Every Monday', 'monthly' => 'On the 1st of each month'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'last_sent_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether it goes out on this day and hasn't already.
     */
    public function isDueOn(Carbon $day): bool
    {
        $onTheDay = $this->frequency === 'monthly' ? $day->day === 1 : $day->isMonday();

        return $onTheDay && ($this->last_sent_on === null || $this->last_sent_on->lt($day->copy()->startOfDay()));
    }
}
