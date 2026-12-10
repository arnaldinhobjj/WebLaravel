<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weekly check of a defibrillator: passed, or what was wrong.
 */
#[Fillable(['checked_on', 'passed', 'faults', 'notes', 'user_id'])]
class DefibrillatorCheck extends Model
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
        return ['defibrillator_id' => 'integer', 'checked_on' => 'date', 'passed' => 'boolean', 'faults' => 'array'];
    }

    /**
     * @return BelongsTo<Defibrillator, $this>
     */
    public function defibrillator(): BelongsTo
    {
        return $this->belongsTo(Defibrillator::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The failed checks, in words.
     *
     * @return list<string>
     */
    public function faultLabels(): array
    {
        return collect($this->faults ?? [])->map(fn (string $key): string => Defibrillator::CHECKS[$key] ?? $key)->values()->all();
    }
}
