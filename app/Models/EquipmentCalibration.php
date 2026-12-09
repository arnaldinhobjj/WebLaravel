<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A calibration of a piece of equipment: when, by whom, the certificate, and
 * when the next one is due.
 */
#[Fillable(['equipment_id', 'calibrated_on', 'next_due_on', 'passed', 'certificate_number', 'calibrated_by', 'note', 'recorded_by_id'])]
class EquipmentCalibration extends Model
{
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['equipment_id' => 'integer', 'recorded_by_id' => 'integer', 'passed' => 'boolean', 'calibrated_on' => 'date', 'next_due_on' => 'date'];
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
