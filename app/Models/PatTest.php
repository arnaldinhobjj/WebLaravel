<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A PAT test of an appliance: pass or fail, and who did it.
 */
#[Fillable(['pat_appliance_id', 'tested_on', 'passed', 'tested_by', 'note', 'user_id'])]
class PatTest extends Model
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
        return ['pat_appliance_id' => 'integer', 'user_id' => 'integer', 'tested_on' => 'date', 'passed' => 'boolean'];
    }

    /**
     * @return BelongsTo<PatAppliance, $this>
     */
    public function appliance(): BelongsTo
    {
        return $this->belongsTo(PatAppliance::class, 'pat_appliance_id');
    }
}
