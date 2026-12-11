<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company event people can sign up to. With a capacity, sign-ups past
 * it go on a waiting list and move up in order as places free.
 */
#[Fillable(['title', 'description', 'location', 'starts_at', 'ends_at', 'capacity', 'signups_close_at', 'ask', 'organiser_id', 'cancelled_at'])]
class CompanyEvent extends Model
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
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'capacity' => 'integer', 'signups_close_at' => 'datetime',
            'organiser_id' => 'integer', 'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organiser_id');
    }

    /**
     * Everyone signed up, in the order they signed up.
     *
     * @return HasMany<EventSignup, $this>
     */
    public function signups(): HasMany
    {
        return $this->hasMany(EventSignup::class)->orderBy('id');
    }

    /**
     * @param  Builder<CompanyEvent>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereNull('cancelled_at')->where('starts_at', '>=', now()->startOfDay());
    }

    public function goingCount(): int
    {
        return $this->signups->where('status', 'going')->count();
    }

    public function placesLeft(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->goingCount());
    }

    /**
     * Sign-ups are open until the closing time (or the start) unless it was cancelled.
     */
    public function signupsOpen(): bool
    {
        return $this->cancelled_at === null && now()->lt($this->signups_close_at ?? $this->starts_at);
    }

    /**
     * Organisers manage their own events; editors manage any.
     */
    public function isManagedBy(User $user): bool
    {
        return $user->can('events.edit') || ($this->organiser_id === $user->id && $user->can('events.create'));
    }

    public function when(): string
    {
        $end = $this->ends_at;

        return $this->starts_at->format('D j M Y, H:i').($end === null ? '' : '–'.($end->isSameDay($this->starts_at) ? $end->format('H:i') : $end->format('D j M, H:i')));
    }
}
