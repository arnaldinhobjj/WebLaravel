<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An examination under the written scheme: safe, safe with repairs by a
 * date, or unsafe and not to be used.
 */
#[Fillable(['pressure_system_id', 'examined_on', 'examiner', 'result', 'repairs_by', 'repairs_done_on', 'findings', 'report_ref', 'user_id'])]
class PressureExamination extends Model
{
    public const RESULTS = ['safe' => 'Safe to use', 'repairs' => 'Safe, with repairs needed', 'unsafe' => 'Unsafe: do not use'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pressure_system_id' => 'integer', 'examined_on' => 'date', 'repairs_by' => 'date', 'repairs_done_on' => 'date', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<PressureSystem, $this>
     */
    public function system(): BelongsTo
    {
        return $this->belongsTo(PressureSystem::class, 'pressure_system_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resultLabel(): string
    {
        return self::RESULTS[$this->result] ?? $this->result;
    }

    public function repairsOutstanding(): bool
    {
        return $this->result === 'repairs' && $this->repairs_done_on === null;
    }

    public function repairsAreLate(): bool
    {
        return $this->repairsOutstanding() && $this->repairs_by !== null && $this->repairs_by->lt(today());
    }
}
