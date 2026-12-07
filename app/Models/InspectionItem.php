<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of an inspection and how it went.
 */
#[Fillable(['inspection_id', 'position', 'question', 'result', 'note'])]
class InspectionItem extends Model
{
    public const PASS = 'pass';

    public const FAIL = 'fail';

    public const NOT_APPLICABLE = 'na';

    /** @var array<string, string> */
    public const RESULTS = [self::PASS => 'Pass', self::FAIL => 'Fail', self::NOT_APPLICABLE => 'N/A'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['inspection_id' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /**
     * @return HasMany<CorrectiveAction, $this>
     */
    public function correctiveActions(): HasMany
    {
        return $this->hasMany(CorrectiveAction::class);
    }

    public function failed(): bool
    {
        return $this->result === self::FAIL;
    }
}
