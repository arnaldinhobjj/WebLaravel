<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A right-to-work check on someone. With a time-limited permission, a
 * follow-up check is needed before it runs out.
 */
#[Fillable(['user_id', 'checked_on', 'method', 'document', 'expires_on', 'notes', 'checked_by_id'])]
class RightToWorkCheck extends Model
{
    /** @var array<string, string> */
    public const METHODS = [
        'manual' => 'Original documents seen',
        'online' => 'Home Office online check (share code)',
        'idvt' => 'Identity service provider (IDVT)',
    ];

    /** @var array<string, string> */
    public const DOCUMENTS = [
        'passport_uk' => 'British or Irish passport',
        'birth_certificate' => 'UK birth certificate with NI number',
        'evisa' => 'eVisa',
        'brp' => 'Biometric residence permit',
        'passport_other' => 'Other passport with visa',
        'other' => 'Other document',
    ];

    /** Days before a time-limited permission runs out that the follow-up shows as due. */
    public const DUE_SOON_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'checked_on' => 'date', 'expires_on' => 'date', 'checked_by_id' => 'integer'];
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
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }

    /**
     * expired (a time-limited permission ran out), due (runs out within
     * DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            $this->expires_on === null => 'ok',
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }
}
