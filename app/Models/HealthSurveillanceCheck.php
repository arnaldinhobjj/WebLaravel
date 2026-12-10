<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A health surveillance check: who, what kind, the outcome and when the
 * next one is due.
 */
#[Fillable(['user_id', 'kind', 'checked_on', 'outcome', 'next_due_on', 'provider', 'notes', 'recorded_by_id'])]
class HealthSurveillanceCheck extends Model
{
    /** @var array<string, array{label: string, months: int}> */
    public const KINDS = [
        'hearing' => ['label' => 'Hearing (audiometry)', 'months' => 12],
        'skin' => ['label' => 'Skin', 'months' => 12],
        'lung' => ['label' => 'Lung function', 'months' => 12],
        'havs' => ['label' => 'Hand-arm vibration', 'months' => 12],
        'vision' => ['label' => 'Eyesight', 'months' => 24],
        'night_work' => ['label' => 'Night worker health assessment', 'months' => 12],
    ];

    /** @var array<string, string> */
    public const OUTCOMES = [
        'fit' => 'Fit',
        'restrictions' => 'Fit with restrictions',
        'refer' => 'Referred to occupational health',
    ];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'checked_on' => 'date', 'next_due_on' => 'date', 'recorded_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public static function kindLabel(string $kind): string
    {
        return self::KINDS[$kind]['label'] ?? $kind;
    }
}
