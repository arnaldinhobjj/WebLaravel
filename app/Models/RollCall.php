<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A fire roll call, for a drill or the real thing.
 */
#[Fillable(['kind', 'started_by_id', 'started_at', 'finished_at', 'notes'])]
class RollCall extends Model
{
    public const KINDS = ['drill' => 'Fire drill', 'real' => 'Real alarm'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_by_id' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'is_running' => 'boolean'];
    }

    /**
     * Keeps is_running in step with finished_at; its unique index allows
     * only one roll call to run at a time.
     */
    protected static function booted(): void
    {
        static::saving(function (self $rollCall): void {
            $rollCall->is_running = $rollCall->finished_at === null ? true : null;
        });
    }

    /**
     * @return HasMany<RollCallEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(RollCallEntry::class)->orderBy('name')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    public function isOpen(): bool
    {
        return $this->finished_at === null;
    }

    /**
     * Minutes from the start to the end, or to now while it is running.
     */
    public function minutes(): int
    {
        return (int) $this->started_at->diffInMinutes($this->finished_at ?? now());
    }
}
