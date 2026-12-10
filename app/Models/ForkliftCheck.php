<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pre-use check of a forklift: what was found wrong, if anything.
 */
#[Fillable(['forklift_id', 'checked_on', 'hours', 'passed', 'faults', 'notes', 'user_id'])]
class ForkliftCheck extends Model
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
        return ['forklift_id' => 'integer', 'checked_on' => 'date', 'hours' => 'integer', 'passed' => 'boolean', 'faults' => 'array', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<int, string>
     */
    public function faultLabels(): array
    {
        return array_map(fn (string $fault): string => Forklift::CHECKS[$fault] ?? $fault, $this->faults ?? []);
    }
}
