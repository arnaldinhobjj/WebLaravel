<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A piece of equipment worth keeping track of: where it is, who has it,
 * whether it works, and when its warranty runs out.
 */
#[Fillable(['asset_tag', 'name', 'category', 'serial', 'status', 'building_id', 'location', 'assigned_to_id', 'supplier_id', 'purchased_on', 'purchase_cost_cents', 'warranty_ends_on', 'calibration_every_months', 'notes', 'useful_life_years', 'residual_cents', 'disposed_on', 'disposal_cents'])]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    protected $table = 'equipment';

    /** @var array<string, string> */
    public const CATEGORIES = ['tools' => 'Tools', 'vehicles' => 'Vehicles', 'it' => 'IT', 'safety' => 'Safety', 'plant' => 'Plant and machinery', 'other' => 'Other'];

    /** @var array<string, string> */
    public const STATUSES = ['in_use' => 'In use', 'in_store' => 'In store', 'in_repair' => 'In repair', 'retired' => 'Retired'];

    /** @var array<string, string> */
    public const TABS = ['all' => 'All', 'mine' => 'With me', 'on_loan' => 'On loan', 'in_repair' => 'In repair', 'warranty' => 'Warranty ending', 'calibration' => 'Calibration due', 'retired' => 'Retired'];

    /**
     * Years over which each category is written off, straight line to nothing.
     *
     * @var array<string, int>
     */
    public const USEFUL_LIFE_YEARS = ['tools' => 5, 'vehicles' => 6, 'it' => 3, 'safety' => 5, 'plant' => 10, 'other' => 5];

    /** Warranties ending within this many days are listed under "Warranty ending". */
    public const WARRANTY_WARNING_DAYS = 60;

    /** Calibration due within this many days is flagged. */
    public const CALIBRATION_WARNING_DAYS = 30;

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
            'building_id' => 'integer',
            'assigned_to_id' => 'integer',
            'supplier_id' => 'integer',
            'purchased_on' => 'date',
            'purchase_cost_cents' => 'integer',
            'warranty_ends_on' => 'date',
            'calibration_every_months' => 'integer',
            'useful_life_years' => 'integer',
            'residual_cents' => 'integer',
            'disposed_on' => 'date',
            'disposal_cents' => 'integer',
        ];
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
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<MaintenanceTask, $this>
     */
    public function maintenanceTasks(): HasMany
    {
        return $this->hasMany(MaintenanceTask::class)->orderBy('next_due_on');
    }

    /**
     * Every loan, latest first.
     *
     * @return HasMany<EquipmentLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(EquipmentLoan::class)->orderByDesc('id');
    }

    /**
     * The loan it is out on, if any.
     *
     * @return HasOne<EquipmentLoan, $this>
     */
    public function currentLoan(): HasOne
    {
        return $this->hasOne(EquipmentLoan::class)->whereNull('returned_at')->latestOfMany();
    }

    /**
     * Whether it can go out on loan: not already out, in repair or retired.
     */
    public function canBeLent(): bool
    {
        return in_array($this->status, ['in_use', 'in_store'], true) && $this->currentLoan === null;
    }

    /**
     * Lends it to someone: they hold it and it is in use until it comes back.
     *
     * @throws ValidationException when it is already out, in repair or retired
     */
    public function lendTo(User $borrower, User $lender, ?string $dueBackOn, ?string $purpose): EquipmentLoan
    {
        return DB::connection($this->getConnectionName())->transaction(function () use ($borrower, $lender, $dueBackOn, $purpose): EquipmentLoan {
            $this->newQuery()->whereKey($this->id)->lockForUpdate()->first();
            $this->load('currentLoan.borrower');
            if (! $this->canBeLent()) {
                throw ValidationException::withMessages(['user_id' => $this->currentLoan !== null
                    ? "{$this->name} is out with {$this->currentLoan->borrower->name}. Take it back first."
                    : "{$this->name} is {$this->statusLabel()}, so it can’t be lent out."]);
            }

            $loan = $this->loans()->create(['user_id' => $borrower->id, 'lent_by_id' => $lender->id, 'due_back_on' => $dueBackOn, 'purpose' => $purpose]);
            $this->update(['assigned_to_id' => $borrower->id, 'status' => 'in_use']);

            return $loan;
        });
    }

    /**
     * Takes it back into store, or into repair when it came back broken.
     */
    public function takeBack(User $receiver, bool $needsRepair, ?string $note): EquipmentLoan
    {
        return DB::connection($this->getConnectionName())->transaction(function () use ($receiver, $needsRepair, $note): EquipmentLoan {
            $loan = $this->loans()->whereNull('returned_at')->lockForUpdate()->firstOrFail();
            $loan->update(['returned_at' => now(), 'returned_to_id' => $receiver->id, 'return_note' => $note]);
            $this->update(['assigned_to_id' => null, 'status' => $needsRepair ? 'in_repair' : 'in_store']);

            return $loan;
        });
    }

    /**
     * @param  Builder<Equipment>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'mine' => $query->where('assigned_to_id', $me->id)->where('status', '!=', 'retired'),
            'on_loan' => $query->whereHas('currentLoan'),
            'in_repair' => $query->where('status', 'in_repair'),
            'warranty' => $query->where('status', '!=', 'retired')->whereNotNull('warranty_ends_on')
                ->whereBetween('warranty_ends_on', [today(), today()->addDays(self::WARRANTY_WARNING_DAYS)]),
            'calibration' => $query->where('status', '!=', 'retired')->whereNotNull('calibration_every_months')
                ->whereDoesntHave('calibrations', fn (Builder $calibration) => $calibration->whereDate('next_due_on', '>', today()->addDays(self::CALIBRATION_WARNING_DAYS))),
            'retired' => $query->where('status', 'retired'),
            default => $query->where('status', '!=', 'retired'),
        };
    }

    /**
     * @return HasMany<EquipmentCalibration, $this>
     */
    public function calibrations(): HasMany
    {
        return $this->hasMany(EquipmentCalibration::class)->orderByDesc('calibrated_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<EquipmentCalibration, $this>
     */
    public function lastCalibration(): HasOne
    {
        return $this->hasOne(EquipmentCalibration::class)->ofMany(['calibrated_on' => 'max', 'id' => 'max']);
    }

    public function needsCalibration(): bool
    {
        return $this->calibration_every_months !== null && $this->status !== 'retired';
    }

    /**
     * When it next needs calibrating: as the last certificate says, or today
     * if it has never been calibrated. Null if it isn't calibrated.
     */
    public function calibrationDueOn(): ?Carbon
    {
        if (! $this->needsCalibration()) {
            return null;
        }

        return $this->lastCalibration?->next_due_on ?? today();
    }

    public function isCalibrationOverdue(): bool
    {
        $due = $this->calibrationDueOn();

        return $due !== null && ($this->lastCalibration === null || $due->lt(today()) || ! $this->lastCalibration->passed);
    }

    public function isCalibrationDueSoon(): bool
    {
        $due = $this->calibrationDueOn();

        return $due !== null && ! $this->isCalibrationOverdue() && $due->lte(today()->addDays(self::CALIBRATION_WARNING_DAYS));
    }

    public function isUnderWarranty(): bool
    {
        return $this->warranty_ends_on !== null && $this->warranty_ends_on->gte(today());
    }

    public function warrantyEndsSoon(): bool
    {
        return $this->status !== 'retired' && $this->isUnderWarranty() && $this->warranty_ends_on->lte(today()->addDays(self::WARRANTY_WARNING_DAYS));
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /**
     * "FV-0042 Cordless drill", for lists that pick equipment.
     */
    public function label(): string
    {
        return "{$this->asset_tag} {$this->name}";
    }

    public function usefulLifeYears(): int
    {
        return $this->useful_life_years ?? self::USEFUL_LIFE_YEARS[$this->category] ?? self::USEFUL_LIFE_YEARS['other'];
    }

    /**
     * What it is worth on the books on a day (today by default): the cost
     * less what it will still be worth at the end of its useful life,
     * written off in a straight line from the day it was bought. Null when
     * the cost or purchase date is not known.
     */
    public function bookValueCents(?CarbonInterface $on = null): ?int
    {
        if ($this->purchase_cost_cents === null || $this->purchased_on === null) {
            return null;
        }

        $residual = min($this->residual_cents ?? 0, $this->purchase_cost_cents);
        $lifeDays = $this->purchased_on->diffInDays($this->depreciatedOn());
        $usedDays = min($lifeDays, max(0, $this->purchased_on->diffInDays(Carbon::parse($on ?? today())->startOfDay(), false)));

        return $residual + (int) round(($this->purchase_cost_cents - $residual) * (1 - $usedDays / $lifeDays));
    }

    /**
     * The day its useful life ends and only the residual value is left.
     */
    public function depreciatedOn(): ?Carbon
    {
        return $this->purchased_on?->copy()->addYears($this->usefulLifeYears());
    }

    /**
     * Past its useful life: written down as far as it goes.
     */
    public function isFullyDepreciated(): bool
    {
        return $this->bookValueCents() !== null && $this->depreciatedOn()->lte(today());
    }

    /**
     * What selling or scrapping it made against what it was still worth on
     * the books that day: positive is a gain, negative a loss. Null until it
     * has been disposed of with a known cost.
     */
    public function disposalGainCents(): ?int
    {
        if ($this->disposed_on === null || $this->bookValueCents($this->disposed_on) === null) {
            return null;
        }

        return ($this->disposal_cents ?? 0) - $this->bookValueCents($this->disposed_on);
    }
}
