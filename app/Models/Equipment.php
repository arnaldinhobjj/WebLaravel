<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A piece of equipment worth keeping track of: where it is, who has it,
 * whether it works, and when its warranty runs out.
 */
#[Fillable(['asset_tag', 'name', 'category', 'serial', 'status', 'building_id', 'location', 'assigned_to_id', 'supplier_id', 'purchased_on', 'purchase_cost_cents', 'warranty_ends_on', 'notes'])]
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
    public const TABS = ['all' => 'All', 'mine' => 'With me', 'in_repair' => 'In repair', 'warranty' => 'Warranty ending', 'retired' => 'Retired'];

    /** Warranties ending within this many days are listed under "Warranty ending". */
    public const WARRANTY_WARNING_DAYS = 60;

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
     * @param  Builder<Equipment>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'mine' => $query->where('assigned_to_id', $me->id)->where('status', '!=', 'retired'),
            'in_repair' => $query->where('status', 'in_repair'),
            'warranty' => $query->where('status', '!=', 'retired')->whereNotNull('warranty_ends_on')
                ->whereBetween('warranty_ends_on', [today(), today()->addDays(self::WARRANTY_WARNING_DAYS)]),
            'retired' => $query->where('status', 'retired'),
            default => $query->where('status', '!=', 'retired'),
        };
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
}
