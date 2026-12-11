<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message between the person who raised a concern and those looking
 * into it. One from an anonymous reporter has no user.
 */
#[Fillable(['whistleblowing_report_id', 'from_reporter', 'user_id', 'body'])]
class WhistleblowingMessage extends Model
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
        return ['whistleblowing_report_id' => 'integer', 'user_id' => 'integer', 'from_reporter' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
