<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A piece of lifting equipment that needs LOLER thorough examinations.
 */
#[Fillable(['reference', 'name', 'kind', 'building_id', 'location', 'swl_kg', 'lifts_people', 'exam_months', 'retired_on'])]
class LiftingEquipment extends Model
{
    protected $table = 'lifting_equipment';

    /** @var array<string, string> */
    public const KINDS = [
        'forklift' => 'Forklift',
        'hoist' => 'Hoist or crane',
        'accessory' => 'Sling or accessory',
        'platform' => 'Access platform',
        'lift' => 'Lift',
        'other' => 'Other',
    ];

    /** @var array<int, string> */
    public const EXAM_MONTHS = [6 => 'Every 6 months', 12 => 'Every year'];

    /** Days ahead that an examination counts as due soon. */
    public const DUE_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'swl_kg' => 'integer', 'lifts_people' => 'boolean', 'exam_months' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<LiftingExamination, $this>
     */
    public function examinations(): HasMany
    {
        return $this->hasMany(LiftingExamination::class)->orderByDesc('examined_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<LiftingExamination, $this>
     */
    public function lastExamination(): HasOne
    {
        return $this->hasOne(LiftingExamination::class)->ofMany(['examined_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<LiftingEquipment>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    /**
     * LOLER: anything that lifts people, and every lifting accessory, is
     * examined at least every 6 months.
     */
    public static function needsSixMonthly(string $kind, bool $liftsPeople): bool
    {
        return $liftsPeople || $kind === 'accessory';
    }

    /**
     * When the next thorough examination is due; null if it has never had one.
     */
    public function nextDueOn(): ?CarbonInterface
    {
        return $this->lastExamination?->examined_on->copy()->addMonthsNoOverflow($this->exam_months);
    }

    /**
     * retired, unsafe (failed its last examination), never (not examined
     * yet), overdue, repair_overdue (defects not fixed by their date),
     * defects (passed with defects to fix), due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $due = $this->nextDueOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastExamination?->result === 'fail' => 'unsafe',
            $due === null => 'never',
            $due->lt(today()) => 'overdue',
            $this->lastExamination->result === 'defects' && $this->lastExamination->fix_by?->lt(today()) => 'repair_overdue',
            $this->lastExamination->result === 'defects' => 'defects',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * Whether it may be used today: examined, in date, not failed and any
     * defects still within their fix-by date.
     */
    public function isSafeToUse(): bool
    {
        return in_array($this->status(), ['ok', 'due', 'defects'], true);
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }

    public function loadLabel(): string
    {
        return $this->swl_kg >= 1000 && $this->swl_kg % 100 === 0
            ? rtrim(rtrim(number_format($this->swl_kg / 1000, 1), '0'), '.').' t'
            : number_format($this->swl_kg).' kg';
    }
}
