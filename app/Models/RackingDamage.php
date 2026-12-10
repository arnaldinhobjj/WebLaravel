<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Damage to racking, graded the SEMA way: red means offload and keep out
 * of use until repaired; amber means repair within four weeks (after which
 * it counts as red); green means note it and watch it.
 */
#[Fillable(['racking_run_id', 'found_on', 'position', 'severity', 'description', 'reported_by_id', 'repaired_on', 'repair_note', 'repaired_by_id'])]
class RackingDamage extends Model
{
    /**
     * @var array<string, array{label: string, action: string}>
     */
    public const SEVERITIES = [
        'red' => ['label' => 'Red', 'action' => 'Offload it now and keep it out of use until it is repaired.'],
        'amber' => ['label' => 'Amber', 'action' => 'Don’t reload the damaged part once emptied; repair within four weeks.'],
        'green' => ['label' => 'Green', 'action' => 'Within limits: note it and check it at the next inspection.'],
    ];

    public const AMBER_DAYS = 28;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['racking_run_id' => 'integer', 'found_on' => 'date', 'repaired_on' => 'date', 'reported_by_id' => 'integer', 'repaired_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<RackingRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(RackingRun::class, 'racking_run_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function repairedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repaired_by_id');
    }

    public function repairBy(): ?CarbonInterface
    {
        return $this->severity === 'amber' ? $this->found_on->copy()->addDays(self::AMBER_DAYS) : null;
    }

    /**
     * Red damage not yet repaired, or amber damage left past its four weeks.
     */
    public function isRed(): bool
    {
        return $this->repaired_on === null && ($this->severity === 'red' || ($this->severity === 'amber' && $this->repairBy()->lt(today())));
    }
}
