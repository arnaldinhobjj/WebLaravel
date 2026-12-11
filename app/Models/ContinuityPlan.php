<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A business continuity plan: the scenario, how fast we need to be back
 * up, what to do first, who to call and where to fall back to. Tested
 * every test_every_months.
 */
#[Fillable(['title', 'scenario', 'owner_id', 'recovery_hours', 'first_steps', 'contacts', 'fallback', 'test_every_months'])]
class ContinuityPlan extends Model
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
        return ['owner_id' => 'integer', 'recovery_hours' => 'integer', 'test_every_months' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<ContinuityExercise, $this>
     */
    public function exercises(): HasMany
    {
        return $this->hasMany(ContinuityExercise::class);
    }

    /**
     * @return HasOne<ContinuityExercise, $this>
     */
    public function latestExercise(): HasOne
    {
        return $this->hasOne(ContinuityExercise::class)->ofMany(['tested_on' => 'max', 'id' => 'max']);
    }

    public static function hoursLabel(int $hours): string
    {
        return $hours >= 48 && $hours % 24 === 0
            ? ($hours / 24).' days'
            : $hours.' '.str('hour')->plural($hours);
    }

    public function recoveryLabel(): string
    {
        return self::hoursLabel($this->recovery_hours);
    }

    /**
     * A cycle after the last test; straight away when it has never been
     * tested.
     */
    public function testDueOn(): CarbonInterface
    {
        return $this->latestExercise?->tested_on->copy()->addMonthsNoOverflow($this->test_every_months) ?? $this->created_at->copy()->startOfDay();
    }

    public function isTestDue(): bool
    {
        return ! $this->testDueOn()->isFuture();
    }

    public function mayBeTestedBy(User $user): bool
    {
        return $user->hasPermission('continuity.edit') || $this->owner_id === $user->id;
    }
}
