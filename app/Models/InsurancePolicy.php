<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An insurance policy, renewed each year.
 */
#[Fillable(['kind', 'insurer', 'broker', 'policy_number', 'cover', 'starts_on', 'ends_on', 'premium_cents', 'excess_cents', 'sum_insured_cents', 'owner_id'])]
class InsurancePolicy extends Model
{
    public const KINDS = [
        'property' => 'Buildings and contents',
        'employers' => 'Employers’ liability',
        'public' => 'Public and products liability',
        'motor' => 'Motor fleet',
        'goods' => 'Goods in transit',
        'cyber' => 'Cyber',
        'engineering' => 'Engineering inspection',
        'other' => 'Other',
    ];

    /** Days before the end that count as renewing soon. */
    public const RENEWING_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'premium_cents' => 'integer', 'excess_cents' => 'integer',
            'sum_insured_cents' => 'integer', 'owner_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<InsuranceClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    public function isExpired(): bool
    {
        return $this->ends_on->lt(today());
    }

    public function renewsSoon(): bool
    {
        return ! $this->isExpired() && $this->ends_on->lte(today()->addDays(self::RENEWING_DAYS));
    }

    public function label(): string
    {
        return (self::KINDS[$this->kind] ?? $this->kind).' · '.$this->insurer;
    }
}
