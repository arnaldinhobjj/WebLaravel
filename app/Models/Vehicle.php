<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company vehicle: who usually drives it, when its MOT and service are
 * due, and its mileage over time.
 */
#[Fillable(['registration', 'make_model', 'kind', 'status', 'user_id', 'mot_due_on', 'service_due_on', 'notes'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const KINDS = ['car' => 'Car', 'van' => 'Van', 'truck' => 'Truck', 'forklift' => 'Forklift', 'other' => 'Other'];

    /** @var array<string, string> */
    public const STATUSES = ['active' => 'In use', 'off_road' => 'Off the road', 'sold' => 'Sold'];

    /** @var array<string, string> */
    public const TABS = ['all' => 'In use', 'due' => 'Due soon', 'off_road' => 'Off the road', 'sold' => 'Sold'];

    /** MOT and service dates within this many days count as due soon. */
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
        return ['user_id' => 'integer', 'mot_due_on' => 'date', 'service_due_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<VehicleReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(VehicleReading::class)->orderByDesc('read_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<VehicleReading, $this>
     */
    public function latestReading(): HasOne
    {
        return $this->hasOne(VehicleReading::class)->ofMany(['read_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return HasMany<FuelFillUp, $this>
     */
    public function fillUps(): HasMany
    {
        return $this->hasMany(FuelFillUp::class)->orderByDesc('filled_on')->orderByDesc('id');
    }

    /**
     * @return HasMany<VehicleBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(VehicleBooking::class)->orderBy('starts_at');
    }

    /**
     * @param  Builder<Vehicle>  $query
     */
    public function scopePool(Builder $query): void
    {
        $query->whereNull('user_id')->where('status', 'active');
    }

    /**
     * Walkaround checks, newest first.
     *
     * @return HasMany<VehicleCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(VehicleCheck::class)->latest('checked_at')->latest('id');
    }

    /**
     * In use, with the MOT or service due within the window or already past.
     *
     * @param  Builder<Vehicle>  $query
     */
    public function scopeDueSoon(Builder $query): void
    {
        $limit = today()->addDays(self::DUE_SOON_DAYS + 1)->toDateString();
        $query->where('status', 'active')->where(fn (Builder $due) => $due->where('mot_due_on', '<', $limit)->orWhere('service_due_on', '<', $limit));
    }

    /**
     * @param  Builder<Vehicle>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'due' => $query->dueSoon(),
            'off_road' => $query->where('status', 'off_road'),
            'sold' => $query->where('status', 'sold'),
            default => $query->where('status', 'active'),
        };
    }

    /**
     * 'overdue', 'soon' or null for a due date.
     */
    public static function dueState(?CarbonInterface $date): ?string
    {
        return match (true) {
            $date === null => null,
            $date->lt(today()) => 'overdue',
            $date->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => null,
        };
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function label(): string
    {
        return "{$this->registration} · {$this->make_model}";
    }
}
