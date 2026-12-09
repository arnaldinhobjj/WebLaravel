<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A public thank-you from one colleague to another, for one of the values.
 */
#[Fillable(['from_id', 'to_id', 'value', 'message'])]
class Thanks extends Model
{
    protected $table = 'thanks';

    /**
     * @var array<string, string>
     */
    public const VALUES = ['teamwork' => 'Teamwork', 'safety' => 'Working safely', 'customers' => 'Looking after customers', 'extra_mile' => 'Going the extra mile', 'ideas' => 'A good idea'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['from_id' => 'integer', 'to_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_id');
    }

    public function valueLabel(): string
    {
        return self::VALUES[$this->value] ?? $this->value;
    }
}
