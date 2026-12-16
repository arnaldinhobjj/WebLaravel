<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A personal access token for the API: whoever holds it reads Fort Vale as
 * its owner, with their permissions. Only a hash is stored; the token is
 * shown once when it's made.
 */
#[Fillable(['user_id', 'name', 'token_hash', 'expires_on', 'last_used_at'])]
#[Hidden(['token_hash'])]
class ApiToken extends Model
{
    public const PREFIX = 'fvp_';

    /** @var array<string, string> how long a new token lasts */
    public const LIFETIMES = ['30' => '30 days', '90' => '90 days', '365' => 'A year', 'never' => 'No end date'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'expires_on' => 'date', 'last_used_at' => 'datetime'];
    }

    /**
     * Makes a token and returns it with its plain text, to show once.
     *
     * @return array{token: ApiToken, plain: string}
     */
    public static function issue(User $person, string $name, ?int $days): array
    {
        $plain = self::PREFIX.Str::random(48);
        $token = self::create([
            'user_id' => $person->id, 'name' => $name, 'token_hash' => hash('sha256', $plain),
            'expires_on' => $days === null ? null : today()->addDays($days),
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    public static function findByPlain(string $plain): ?self
    {
        return $plain === '' ? null : self::with('user')->where('token_hash', hash('sha256', $plain))->first();
    }

    public function hasExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
