<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A fire alarm call point (the break-glass box). The weekly alarm test
 * uses a different one each week, the one tested longest ago first.
 */
#[Fillable(['code', 'location', 'building_id'])]
class FireCallPoint extends Model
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
        return ['building_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<FireAlarmTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(FireAlarmTest::class)->latest('tested_at');
    }

    /**
     * @return HasOne<FireAlarmTest, $this>
     */
    public function lastTest(): HasOne
    {
        return $this->hasOne(FireAlarmTest::class)->ofMany(['tested_at' => 'max', 'id' => 'max']);
    }

    public function label(): string
    {
        return "{$this->code} · {$this->location}";
    }
}
