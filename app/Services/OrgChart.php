<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who reports to whom, built from each person's manager. Loops (A manages
 * B who manages A) can't be saved any more, but any left in old data are
 * broken where they are found so every person appears exactly once.
 * Deactivated accounts are left out.
 */
class OrgChart
{
    /** How far up a chain of managers is followed before giving up. */
    public const MAX_DEPTH = 50;

    /** @var Collection<int, User> */
    private Collection $people;

    /** @var Collection<int, Collection<int, User>> */
    private Collection $reports;

    /** @var array<int, true> */
    private array $placed = [];

    public function __construct()
    {
        $this->people = User::active()->with('department:id,name')->orderBy('name')
            ->get(['id', 'name', 'username', 'job_title', 'manager_id', 'department_id'])->keyBy('id');
        $this->reports = $this->people->groupBy(fn (User $person): int => (int) $person->manager_id);
    }

    /**
     * The whole chart, or just one person's part of it: a list of top
     * people, each with their reports below them.
     *
     * @return list<array{person: User, size: int, reports: list<array<string, mixed>>}>
     */
    public function tree(?User $top = null): array
    {
        $this->placed = [];
        if ($top !== null) {
            return $this->people->has($top->id) ? [$this->node($this->people->get($top->id))] : [];
        }

        $roots = $this->people->filter(fn (User $person): bool => $person->manager_id === null || ! $this->people->has($person->manager_id));
        $tree = $roots->map(fn (User $person): array => $this->node($person))->values()->all();
        foreach ($this->people as $person) {
            if (! isset($this->placed[$person->id])) {
                $tree[] = $this->node($person);
            }
        }

        return $tree;
    }

    /**
     * A person's managers, nearest first, stopping at a loop.
     *
     * @return list<User>
     */
    public function chainAbove(User $person): array
    {
        $chain = [];
        $seen = [$person->id => true];
        $managerId = $this->people->get($person->id)?->manager_id;
        while ($managerId !== null && ! isset($seen[$managerId]) && $this->people->has($managerId) && count($chain) < self::MAX_DEPTH) {
            $chain[] = $manager = $this->people->get($managerId);
            $seen[$managerId] = true;
            $managerId = $manager->manager_id;
        }

        return $chain;
    }

    /**
     * Whether making $managerId the manager of $personId would close a
     * loop, because the manager already reports to them somewhere up the line.
     */
    public static function wouldLoop(int $personId, int $managerId): bool
    {
        $seen = [];
        $id = $managerId;
        while ($id !== null && ! isset($seen[$id]) && count($seen) < self::MAX_DEPTH) {
            if ($id === $personId) {
                return true;
            }
            $seen[$id] = true;
            $next = User::whereKey($id)->value('manager_id');
            $id = $next === null ? null : (int) $next;
        }

        return false;
    }

    /**
     * @return array{person: User, size: int, reports: list<array<string, mixed>>}
     */
    private function node(User $person): array
    {
        $this->placed[$person->id] = true;
        $reports = [];
        foreach ($this->reports->get($person->id, collect()) as $report) {
            if (! isset($this->placed[$report->id])) {
                $reports[] = $this->node($report);
            }
        }

        return ['person' => $person, 'size' => array_sum(array_map(fn (array $node): int => 1 + $node['size'], $reports)), 'reports' => $reports];
    }
}
