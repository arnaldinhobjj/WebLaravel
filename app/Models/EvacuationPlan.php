<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A personal emergency evacuation plan (PEEP): how someone who needs help
 * is alerted and gets out, and who helps them. Reviewed every year, or
 * kept until a temporary need (an injury, late pregnancy) ends.
 */
#[Fillable(['user_id', 'building_id', 'location', 'needs', 'temporary_until', 'alert', 'route', 'equipment', 'reviewed_on', 'agreed_at', 'author_id'])]
class EvacuationPlan extends Model
{
    /** @var array<string, string> */
    public const NEEDS = [
        'mobility' => 'Mobility: uses a wheelchair, can’t manage stairs quickly',
        'visual' => 'Sight',
        'hearing' => 'Hearing: may not hear the alarm',
        'cognitive' => 'Understanding or remembering what to do',
        'medical' => 'A medical condition, e.g. breathing',
        'other' => 'Something else',
    ];

    public const REVIEW_MONTHS = 12;

    public const DUE_SOON_DAYS = 30;

    public const MAX_BUDDIES = 4;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'building_id' => 'integer', 'needs' => 'array', 'temporary_until' => 'date',
            'reviewed_on' => 'date', 'agreed_at' => 'datetime', 'author_id' => 'integer',
        ];
    }

    /**
     * A fingerprint of what the person reads and agrees to: where they are,
     * what they need, the route, equipment, alert and their buddies. The
     * agree form sends it, so a plan changed since they opened it isn't
     * agreed unread.
     */
    public function agreementVersion(): string
    {
        return hash('sha256', (string) json_encode([
            $this->building_id, $this->location, $this->needs, $this->temporary_until?->toDateString(), $this->alert, $this->route, $this->equipment,
            $this->buddies()->pluck('users.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
        ]));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function buddies(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'evacuation_plan_buddies')->orderBy('name');
    }

    /**
     * Whether someone may read this plan: its person, their buddies, and
     * those who see every plan.
     */
    public function isVisibleTo(User $user): bool
    {
        return $user->can('peeps.view_all') || $this->user_id === $user->id || $this->buddies->contains('id', $user->id);
    }

    public function reviewDueOn(): CarbonInterface
    {
        return $this->reviewed_on->copy()->addMonthsNoOverflow(self::REVIEW_MONTHS);
    }

    /**
     * ended (a temporary need that has passed: remove the plan or make it
     * permanent), overdue (review), due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            $this->temporary_until !== null && $this->temporary_until->lt(today()) => 'ended',
            $this->reviewDueOn()->lt(today()) => 'overdue',
            $this->reviewDueOn()->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    public function needLabels(): string
    {
        return collect($this->needs)->map(fn (string $need): string => str(self::NEEDS[$need] ?? $need)->before(':')->toString())->implode(', ');
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
