<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A thorough examination and test of an LEV system by a competent person.
 */
#[Fillable(['examined_on', 'examiner', 'passed', 'measured_velocity', 'findings', 'report_ref', 'user_id'])]
class LevExamination extends Model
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
        return ['lev_system_id' => 'integer', 'examined_on' => 'date', 'passed' => 'boolean', 'measured_velocity' => 'float', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
