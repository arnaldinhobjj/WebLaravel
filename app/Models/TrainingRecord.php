<?php

namespace App\Models;

use Database\Factories\TrainingRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone completed a course on a day. Only their latest completion of a
 * course counts for whether they are trained now.
 */
#[Fillable(['user_id', 'training_course_id', 'completed_on', 'expires_on', 'note', 'recorded_by_id'])]
class TrainingRecord extends Model
{
    /** @use HasFactory<TrainingRecordFactory> */
    use HasFactory;

    /** Certificates running out within this many days are flagged. */
    public const EXPIRING_WITHIN_DAYS = 30;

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
            'user_id' => 'integer',
            'training_course_id' => 'integer',
            'recorded_by_id' => 'integer',
            'completed_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<TrainingCourse, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class, 'training_course_id');
    }

    /**
     * @return 'valid'|'expiring'|'expired'
     */
    public function state(): string
    {
        return match (true) {
            $this->expires_on === null => 'valid',
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(self::EXPIRING_WITHIN_DAYS)) => 'expiring',
            default => 'valid',
        };
    }
}
