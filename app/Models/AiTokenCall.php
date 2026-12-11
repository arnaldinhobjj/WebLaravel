<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A record of one thing an AI did in Fort Vale with a token.
 */
#[Fillable(['token_id', 'tool', 'ok', 'summary'])]
class AiTokenCall extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** How long the record of what an AI did is kept, in days. */
    public const KEEP_DAYS = 365;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }

    /**
     * @return Builder<AiTokenCall>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
