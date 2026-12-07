<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * First aid given to someone: a person on the staff list or a visitor named
 * by hand. Health data, so only people with the first aid permission see it.
 */
#[Fillable(['occurred_at', 'user_id', 'patient_name', 'location', 'injury', 'treatment', 'outcome', 'treated_by_id'])]
class FirstAidTreatment extends Model
{
    /** @var array<string, string> */
    public const OUTCOMES = [
        'work' => 'Back to work',
        'home' => 'Sent home',
        'doctor' => 'Told to see a GP',
        'hospital' => 'Went to hospital',
        'ambulance' => 'Ambulance called',
    ];

    /** Outcomes that should also be reported as an incident. */
    public const SERIOUS = ['hospital', 'ambulance'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'treated_by_id' => 'integer', 'occurred_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function treatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'treated_by_id');
    }

    public function patient(): string
    {
        return $this->person?->name ?? $this->patient_name ?? 'Someone';
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOMES[$this->outcome] ?? $this->outcome;
    }

    public function isSerious(): bool
    {
        return in_array($this->outcome, self::SERIOUS, true);
    }
}
