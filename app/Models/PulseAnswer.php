<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One anonymous answer to the weekly pulse: how the week went, 1 to 5, and
 * an optional comment. It holds no name and no time on purpose.
 */
#[Fillable(['week_start', 'score', 'comment'])]
class PulseAnswer extends Model
{
    public $timestamps = false;

    /**
     * @var array<int, string>
     */
    public const SCORES = [1 => 'Awful', 2 => 'Poor', 3 => 'OK', 4 => 'Good', 5 => 'Great'];

    /**
     * A week's results show only once this many people have answered, so
     * a small group's answers can't be picked out.
     */
    public const MIN_TO_SHOW = 3;

    public const WEEKS_SHOWN = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['week_start' => 'date', 'score' => 'integer'];
    }

    /**
     * Monday of the current week: the week people are answering for.
     */
    public static function currentWeek(): CarbonImmutable
    {
        return CarbonImmutable::today()->startOfWeek();
    }
}
