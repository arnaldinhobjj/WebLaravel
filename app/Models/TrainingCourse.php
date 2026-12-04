<?php

namespace App\Models;

use Database\Factories\TrainingCourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A course or certificate, such as "First aid". With `valid_for_months`
 * it has to be renewed; without, it never expires.
 */
#[Fillable(['name', 'description', 'valid_for_months'])]
class TrainingCourse extends Model
{
    /** @use HasFactory<TrainingCourseFactory> */
    use HasFactory;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valid_for_months' => 'integer'];
    }

    /**
     * @return HasMany<TrainingRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(TrainingRecord::class);
    }

    /**
     * When a completion on $completedOn runs out, or null if it never does.
     */
    public function expiryFor(Carbon $completedOn): ?Carbon
    {
        return $this->valid_for_months === null ? null : $completedOn->copy()->addMonthsNoOverflow($this->valid_for_months);
    }

    public function validityLabel(): string
    {
        return match (true) {
            $this->valid_for_months === null => 'Never expires',
            $this->valid_for_months % 12 === 0 => 'Valid '.($this->valid_for_months / 12).' '.str('year')->plural($this->valid_for_months / 12),
            default => "Valid {$this->valid_for_months} ".str('month')->plural($this->valid_for_months),
        };
    }
}
