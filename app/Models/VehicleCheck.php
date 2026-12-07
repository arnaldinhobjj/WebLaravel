<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A driver's walkaround check of a vehicle before using it: which items
 * had a defect, a note, and whether it was safe to drive.
 */
#[Fillable(['vehicle_id', 'user_id', 'checked_at', 'defects', 'note', 'safe_to_drive'])]
class VehicleCheck extends Model
{
    /**
     * What a walkaround check covers.
     *
     * @var array<string, string>
     */
    public const ITEMS = [
        'tyres' => 'Tyres and wheel nuts',
        'lights' => 'Lights and indicators',
        'mirrors' => 'Mirrors and glass',
        'wipers' => 'Wipers and screenwash',
        'brakes' => 'Brakes',
        'fluids' => 'Oil, coolant and fuel leaks',
        'dashboard' => 'Dashboard warning lights',
        'seatbelts' => 'Seatbelts',
        'horn' => 'Horn',
        'body' => 'Bodywork, doors and load secure',
    ];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['vehicle_id' => 'integer', 'user_id' => 'integer', 'checked_at' => 'datetime', 'defects' => 'array', 'safe_to_drive' => 'boolean'];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<string>
     */
    public function defectLabels(): array
    {
        return array_values(array_map(fn (string $item): string => self::ITEMS[$item] ?? $item, $this->defects ?? []));
    }
}
