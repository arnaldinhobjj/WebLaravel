<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where someone is on a day, for the in/out board.
 */
#[Fillable(['user_id', 'on_date', 'status', 'note'])]
class Whereabouts extends Model
{
    protected $table = 'whereabouts';

    public const STATUSES = ['office' => 'In the office', 'home' => 'Working from home', 'site' => 'On another site', 'out' => 'Out'];

    /** How many days ahead people can say where they'll be. */
    public const AHEAD_DAYS = 6;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'on_date' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
