<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A maintenance task was done on a day, by someone, with an optional note.
 */
#[Fillable(['user_id', 'done_on', 'due_on', 'note'])]
class MaintenanceLog extends Model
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
        return ['maintenance_task_id' => 'integer', 'user_id' => 'integer', 'done_on' => 'date', 'due_on' => 'date'];
    }

    /**
     * @return BelongsTo<MaintenanceTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTask::class, 'maintenance_task_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
