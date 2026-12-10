<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A check that a backup ran, or a test restore from it.
 */
#[Fillable(['backup_job_id', 'checked_on', 'kind', 'result', 'restore_minutes', 'notes', 'checked_by_id'])]
class BackupCheck extends Model
{
    public const KINDS = ['backup' => 'Backups ran', 'restore' => 'Test restore'];

    public const RESULTS = ['ok' => 'OK', 'failed' => 'Failed'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['backup_job_id' => 'integer', 'checked_by_id' => 'integer', 'restore_minutes' => 'integer', 'checked_on' => 'date'];
    }

    /**
     * @return BelongsTo<BackupJob, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'backup_job_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }
}
