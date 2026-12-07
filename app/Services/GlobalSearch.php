<?php

namespace App\Services;

use App\Models\ParkingPermit;
use App\Models\PolicyDocument;
use App\Models\SiteKey;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkPermit;
use Illuminate\Database\Eloquent\Builder;

/**
 * The search box across registers: people, keys, parking, permits to work,
 * the fleet and policies. Each part is only searched when the person may see
 * that register.
 */
class GlobalSearch
{
    public const PER_GROUP = 6;

    public const MIN_LENGTH = 2;

    /**
     * Results grouped by register; empty groups are left out.
     *
     * @return list<array{label: string, more: string|null, items: list<array{title: string, detail: string, url: string}>}>
     */
    public static function for(User $me, string $term, int $perGroup = self::PER_GROUP): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }
        $like = '%'.mb_strtolower($term).'%';
        $registration = ParkingPermit::normaliseRegistration($term);
        $lower = fn (Builder $query, string $column) => $query->orWhereRaw("lower({$column}) like ?", [$like]);

        $groups = [];

        if ($me->hasPermission('directory.view')) {
            $groups[] = ['People', route('directory.index', ['q' => $term]), User::query()
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'name'), 'job_title'), 'email'))
                ->orderBy('name')->limit($perGroup)->get()
                ->map(fn (User $person): array => ['title' => $person->name, 'detail' => $person->job_title ?? '', 'url' => route('directory.show', $person)])];
        }

        if ($me->hasPermission('keys.view')) {
            $groups[] = ['Keys', route('keys.index', ['q' => $term]), SiteKey::query()
                ->where(fn (Builder $query) => $lower($lower($query, 'code'), 'opens'))
                ->orderBy('code')->limit($perGroup)->get()
                ->map(fn (SiteKey $key): array => ['title' => $key->code, 'detail' => $key->opens, 'url' => route('keys.show', $key)])];
        }

        if ($me->hasPermission('parking.view')) {
            $groups[] = ['Parking permits', route('parking.index', ['q' => $term, 'tab' => 'all']), ParkingPermit::query()
                ->where(function (Builder $query) use ($lower, $registration): void {
                    $lower($lower($query, 'holder_name'), 'vehicle');
                    if ($registration !== '') {
                        $query->orWhere('registration', 'like', "%{$registration}%");
                    }
                })
                ->with('holder')->latest('valid_until')->limit($perGroup)->get()
                ->map(fn (ParkingPermit $permit): array => [
                    'title' => $permit->registration,
                    'detail' => collect([$permit->holderLabel(), $permit->vehicle, $permit->revoked_at ? 'revoked' : ($permit->valid_until->lt(today()) ? 'expired' : 'until '.$permit->valid_until->format('j M Y'))])->filter()->implode(' · '),
                    'url' => route('parking.index', ['q' => $permit->registration, 'tab' => 'all']),
                ])];
        }

        if ($me->hasPermission('work_permits.view')) {
            $number = preg_match('/^(?:ptw-?)?0*(\d+)$/i', $term, $match) ? (int) $match[1] : null;
            $groups[] = ['Permits to work', route('permits.index'), WorkPermit::query()
                ->where(function (Builder $query) use ($lower, $number): void {
                    $lower($lower($query, 'title'), 'location');
                    if ($number !== null) {
                        $query->orWhere('id', $number);
                    }
                })
                ->latest('starts_at')->limit($perGroup)->get()
                ->map(fn (WorkPermit $permit): array => ['title' => "{$permit->reference()} {$permit->title}", 'detail' => $permit->typeLabel().' · '.$permit->starts_at->format('j M Y'), 'url' => route('permits.show', $permit)])];
        }

        if ($me->hasPermission('fleet.view')) {
            $groups[] = ['Fleet', route('fleet.index', ['q' => $term]), Vehicle::query()
                ->where(function (Builder $query) use ($lower, $registration): void {
                    $lower($query, 'make_model');
                    if ($registration !== '') {
                        $query->orWhere('registration', 'like', "%{$registration}%");
                    }
                })
                ->orderBy('registration')->limit($perGroup)->get()
                ->map(fn (Vehicle $vehicle): array => ['title' => $vehicle->registration, 'detail' => $vehicle->make_model, 'url' => route('fleet.show', $vehicle)])];
        }

        if ($me->hasPermission('policies.view')) {
            $groups[] = ['Policies', route('policies.index'), PolicyDocument::query()
                ->when(! $me->hasPermission('policies.edit'), fn (Builder $query) => $query->for($me))
                ->where(fn (Builder $query) => $lower($lower($lower($query, 'title'), 'summary'), 'body'))
                ->orderBy('title')->limit($perGroup)->get()
                ->map(fn (PolicyDocument $policy): array => ['title' => $policy->title, 'detail' => $policy->summary ?? 'Version '.$policy->version, 'url' => route('policies.show', $policy)])];
        }

        return collect($groups)
            ->filter(fn (array $group): bool => $group[2]->isNotEmpty())
            ->map(fn (array $group): array => ['label' => $group[0], 'more' => $group[2]->count() >= $perGroup ? $group[1] : null, 'items' => $group[2]->values()->all()])
            ->values()->all();
    }
}
