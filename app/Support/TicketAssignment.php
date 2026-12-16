<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who a new ticket goes to when nobody chose an assignee: per category,
 * always one person, taking turns, or whoever has the fewest open tickets.
 * Only active people who can edit tickets, and aren't out of office, are picked.
 */
class TicketAssignment
{
    public const MODES = [
        'off' => 'Leave unassigned',
        'person' => 'Always the first person listed',
        'turns' => 'Take turns',
        'least_busy' => 'Whoever has the fewest open tickets',
    ];

    /**
     * @return array<string, array{mode: string, people: list<int>}>
     */
    public static function rules(): array
    {
        $saved = (array) AppSetting::get('tickets.assignment', []);

        return collect(Ticket::CATEGORIES)->map(fn (string $label, string $category): array => [
            'mode' => array_key_exists($saved[$category]['mode'] ?? '', self::MODES) ? $saved[$category]['mode'] : 'off',
            'people' => array_values(array_map('intval', (array) ($saved[$category]['people'] ?? []))),
        ])->all();
    }

    /**
     * @param  array<string, array{mode: string, people: list<int>}>  $rules
     */
    public static function save(array $rules): void
    {
        AppSetting::put('tickets.assignment', $rules);
    }

    /**
     * The person a new ticket in this category should go to, if a rule says so.
     */
    public static function pick(string $category): ?User
    {
        $rule = self::rules()[$category] ?? null;
        if ($rule === null || $rule['mode'] === 'off' || $rule['people'] === []) {
            return null;
        }

        $order = array_flip($rule['people']);
        /** @var Collection<int, User> $people */
        $people = User::withPermissionsLoaded(User::active()->with(['tags', 'department.tags'])->whereKey($rule['people'])->get())
            ->filter(fn (User $person): bool => $person->hasPermission('tickets.edit') && ! $person->isAwayToday())
            ->sortBy(fn (User $person): int => $order[$person->id])
            ->values();
        if ($people->isEmpty()) {
            return null;
        }

        return match ($rule['mode']) {
            'turns' => self::nextInTurn($category, $people),
            'least_busy' => self::leastBusy($people),
            default => $people->first(),
        };
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private static function nextInTurn(string $category, Collection $people): User
    {
        $key = "tickets.assignment.last.{$category}";
        $last = (int) AppSetting::get($key, 0);
        $position = $people->search(fn (User $person): bool => $person->id === $last);
        $next = $position === false ? $people->first() : $people->get(($position + 1) % $people->count());
        AppSetting::put($key, $next->id);

        return $next;
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private static function leastBusy(Collection $people): User
    {
        $open = Ticket::query()->active()->whereIn('assignee_id', $people->modelKeys())
            ->selectRaw('assignee_id, count(*) as open_count')->groupBy('assignee_id')->pluck('open_count', 'assignee_id');

        return $people->sortBy(fn (User $person, int $index): array => [(int) ($open[$person->id] ?? 0), $index])->first();
    }
}
