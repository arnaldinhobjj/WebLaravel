<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A leaver's checklist: the standard tasks as they were on the day it was
 * made, each ticked off with who did it, alongside what the leaver still
 * has to hand back.
 */
#[Fillable(['user_id', 'leaves_on', 'created_by_id'])]
class LeaverChecklist extends Model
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
        return ['user_id' => 'integer', 'created_by_id' => 'integer', 'leaves_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return HasOne<ExitInterview, $this>
     */
    public function exitInterview(): HasOne
    {
        return $this->hasOne(ExitInterview::class);
    }

    /**
     * @return HasMany<LeaverItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(LeaverItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * What the leaver still has from the registers: keys, equipment on loan,
     * a locker, parking permits and access badges or fobs. Each comes with
     * the permission needed to follow its link.
     *
     * @return list<array{what: string, detail: string, url: string, can: string}>
     */
    public function holdings(): array
    {
        if ($this->user_id === null) {
            return [];
        }

        $keys = KeyIssue::with('siteKey')->where('user_id', $this->user_id)->whereNull('returned_at')->get()
            ->map(fn (KeyIssue $issue): array => ['what' => 'Key', 'detail' => $issue->siteKey?->label() ?? 'A key', 'url' => route('keys.show', $issue->site_key_id), 'can' => 'keys.view']);
        $loans = EquipmentLoan::with('equipment')->where('user_id', $this->user_id)->out()->get()
            ->map(fn (EquipmentLoan $loan): array => ['what' => 'On loan', 'detail' => $loan->equipment?->label() ?? 'Equipment', 'url' => route('equipment.show', $loan->equipment_id), 'can' => 'equipment.view']);
        $lockers = Locker::with('bank')->where('user_id', $this->user_id)->get()
            ->map(fn (Locker $locker): array => ['what' => 'Locker', 'detail' => $locker->label().($locker->bank ? " · {$locker->bank->name}" : ''), 'url' => route('lockers.show', $locker->locker_bank_id), 'can' => 'lockers.view']);
        $permits = ParkingPermit::where('user_id', $this->user_id)->current()->get()
            ->map(fn (ParkingPermit $permit): array => ['what' => 'Parking permit', 'detail' => "{$permit->registration} · valid to {$permit->valid_until->format('j M Y')}", 'url' => route('parking.index', ['q' => $permit->registration]), 'can' => 'parking.view']);
        $credentials = AccessCredential::where('user_id', $this->user_id)->outstanding()->get()
            ->map(fn (AccessCredential $credential): array => ['what' => AccessCredential::KINDS[$credential->kind] ?? 'Access', 'detail' => $credential->number, 'url' => route('access.index', ['q' => $credential->number]), 'can' => 'access.view']);

        return [...$keys, ...$loans, ...$lockers, ...$permits, ...$credentials];
    }
}
