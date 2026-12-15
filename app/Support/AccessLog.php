<?php

namespace App\Support;

use App\Models\AccessChange;
use App\Models\Department;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Notes each change to tags, departments and people on the Tags page's
 * history, with who made it.
 */
class AccessLog
{
    /**
     * @param  list<string>  $details  One line per thing that changed.
     */
    public static function record(string $action, Tag|Department|User $subject, array $details = [], ?User $by = null): AccessChange
    {
        $by ??= Auth::user();

        return AccessChange::create([
            'user_id' => $by?->getKey(),
            'subject_type' => match (true) {
                $subject instanceof Tag => 'tag',
                $subject instanceof Department => 'department',
                default => 'person',
            },
            'subject_id' => $subject->getKey(),
            'subject_name' => mb_substr((string) $subject->name, 0, 120),
            'action' => $action,
            'details' => $details === [] ? null : array_values($details),
        ]);
    }

    /**
     * "Added: Tickets: Edit" and "Removed: …" lines for a change of permissions.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<string>
     */
    public static function permissionChanges(array $before, array $after): array
    {
        $lines = [];
        foreach (['Added' => array_diff($after, $before), 'Removed' => array_diff($before, $after)] as $label => $permissions) {
            $summary = collect(PagePermissions::summary(array_values($permissions)))
                ->map(fn (array $abilities, string $page): string => $page.': '.implode(', ', $abilities))
                ->join(' · ');
            if ($summary !== '') {
                $lines[] = "{$label} {$summary}";
            }
        }

        return $lines;
    }

    /**
     * "Tags added: Finance" and "Tags removed: …" lines for a change of tags.
     *
     * @param  list<int>  $before
     * @param  list<int>  $after
     * @return list<string>
     */
    public static function tagChanges(array $before, array $after): array
    {
        $lines = [];
        foreach (['Tags added' => array_diff($after, $before), 'Tags removed' => array_diff($before, $after)] as $label => $ids) {
            if ($ids !== []) {
                $lines[] = $label.': '.Tag::whereKey(array_values($ids))->orderBy('name')->pluck('name')->join(', ');
            }
        }

        return $lines;
    }
}
