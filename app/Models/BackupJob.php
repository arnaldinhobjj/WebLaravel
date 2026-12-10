<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A backup: what it covers, where it goes and how often. Someone checks
 * regularly that it ran, and now and then restores from it to prove it
 * works.
 */
#[Fillable(['name', 'covers', 'destination', 'frequency', 'offsite', 'restore_test_every_months', 'owner_id', 'status'])]
class BackupJob extends Model
{
    public const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    /**
     * How often someone checks that a backup ran, by how often it runs.
     */
    public const CHECK_EVERY_DAYS = ['daily' => 7, 'weekly' => 14, 'monthly' => 31];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'offsite' => 'boolean', 'restore_test_every_months' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<BackupCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(BackupCheck::class);
    }

    /**
     * @return HasOne<BackupCheck, $this>
     */
    public function latestCheck(): HasOne
    {
        return $this->hasOne(BackupCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return HasOne<BackupCheck, $this>
     */
    public function latestBackupCheck(): HasOne
    {
        return $this->hasOne(BackupCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'backup'));
    }

    /**
     * @return HasOne<BackupCheck, $this>
     */
    public function latestRestoreTest(): HasOne
    {
        return $this->hasOne(BackupCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'restore'));
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * The last check of any kind failed and nothing has passed since.
     */
    public function isFailing(): bool
    {
        return $this->latestCheck?->result === 'failed';
    }

    /**
     * A check that it ran is due a few days after the last one, or straight
     * away when it has never been checked.
     */
    public function checkDueOn(): CarbonInterface
    {
        return $this->latestBackupCheck?->checked_on->copy()->addDays(self::CHECK_EVERY_DAYS[$this->frequency] ?? 7) ?? $this->created_at->copy()->startOfDay();
    }

    public function isCheckDue(): bool
    {
        return $this->isActive() && ! $this->checkDueOn()->isFuture();
    }

    public function restoreTestDueOn(): CarbonInterface
    {
        return $this->latestRestoreTest?->checked_on->copy()->addMonthsNoOverflow($this->restore_test_every_months) ?? $this->created_at->copy()->startOfDay();
    }

    public function isRestoreTestDue(): bool
    {
        return $this->isActive() && ! $this->restoreTestDueOn()->isFuture();
    }

    public function mayBeCheckedBy(User $user): bool
    {
        return $this->isActive() && ($user->hasPermission('backups.edit') || $this->owner_id === $user->id);
    }
}
