<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A LOLER thorough examination by a competent person, and what it found.
 */
#[Fillable(['examined_on', 'examiner', 'result', 'defects', 'fix_by', 'report_ref', 'user_id'])]
class LiftingExamination extends Model
{
    /** @var array<string, string> */
    public const RESULTS = ['pass' => 'Safe, no defects', 'defects' => 'Safe, defects to fix', 'fail' => 'Not safe to use'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['examined_on' => 'date', 'fix_by' => 'date'];
    }

    /**
     * @return BelongsTo<LiftingEquipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(LiftingEquipment::class, 'lifting_equipment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
