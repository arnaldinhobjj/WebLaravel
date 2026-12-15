<?php

namespace App\Http\Controllers;

use App\Models\AccessChange;
use App\Models\Department;
use App\Models\Tag;
use App\Models\User;
use App\Support\AccessGuard;
use App\Support\AccessLog;
use App\Support\CurrentUser;
use App\Support\PagePermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The Tags page: tags and their permissions, departments and the tags they
 * grant, people with what they can do, and the history of changes.
 */
class TagController extends Controller
{
    /** How many recent changes the Tags page shows. */
    public const RECENT_CHANGES = 25;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $people = User::withPermissionsLoaded(User::active()->with(['tags', 'department.tags'])->orderBy('name')->get());
        $lookup = (string) $request->query('can', '');
        $lookup = $me->can('people.view') && PagePermissions::exists($lookup) ? $lookup : null;

        return view('tags.index', [
            'tags' => Tag::with('departments')->withCount(['users' => fn ($query) => $query->active()])->orderByDesc('is_everyone')->orderBy('name')->get(),
            'departments' => Department::with(['tags', 'users' => fn ($query) => $query->active()])->orderBy('name')->get(),
            'people' => $people,
            'deactivated' => $me->can('people.view') ? User::whereNotNull('deactivated_at')->with('department')->orderBy('name')->get() : collect(),
            'changes' => $this->recentChanges($me),
            'permissionOptions' => PagePermissions::all(),
            'lookup' => $lookup,
            'holders' => $lookup === null ? collect() : $this->holders($people, $lookup),
        ]);
    }

    public function create(): View
    {
        return view('tags.form', ['tag' => new Tag(['permissions' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tag = Tag::create($this->validated($request));
        AccessLog::record('created', $tag, AccessLog::permissionChanges([], $tag->permissions));

        return redirect()->route('tags.index')->with('status', "Tag “{$tag->name}” created.");
    }

    public function edit(Tag $tag): View
    {
        $tag->load([
            'users' => fn ($query) => $query->active(),
            'departments' => fn ($query) => $query->withCount(['users' => fn ($users) => $users->active()]),
        ]);

        return view('tags.form', ['tag' => $tag, 'reach' => $this->reach($tag)]);
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $data = $this->validated($request, $tag);
        if ($tag->is_everyone) {
            $data['name'] = $tag->name;
        }
        $before = ['name' => $tag->name, 'permissions' => $tag->permissions ?? []];

        AccessGuard::keepAManager(function () use ($tag, $data, $before) {
            $tag->update($data);
            $details = AccessLog::permissionChanges($before['permissions'], $tag->permissions);
            if ($before['name'] !== $tag->name) {
                array_unshift($details, "Renamed from “{$before['name']}”");
            }
            AccessLog::record('updated', $tag, $details);
        });

        return redirect()->route('tags.index')->with('status', "Tag “{$tag->name}” saved.");
    }

    /**
     * Starts a new tag with the same permissions as this one.
     */
    public function copy(Tag $tag): RedirectResponse
    {
        $name = $this->copyName($tag->name);
        $copy = Tag::create(['name' => $name, 'description' => $tag->description, 'permissions' => $tag->permissions ?? []]);
        AccessLog::record('created', $copy, ["Copied from “{$tag->name}”"]);

        return redirect()->route('tags.edit', $copy)->with('status', "Tag “{$copy->name}” created with the same permissions as “{$tag->name}”. Rename it and change what it allows.");
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        if ($tag->is_everyone) {
            throw ValidationException::withMessages(['permissions' => 'The Everyone tag can’t be deleted. Untick its permissions instead.']);
        }

        AccessGuard::keepAManager(function () use ($tag) {
            $tag->delete();
            AccessLog::record('deleted', $tag);
        });

        return redirect()->route('tags.index')->with('status', "Tag “{$tag->name}” deleted.");
    }

    /**
     * The people with an active account who have a tag: directly, through a
     * department, or (for Everyone) all of them.
     *
     * @return Collection<int, User>
     */
    public static function reach(Tag $tag): Collection
    {
        if ($tag->is_everyone) {
            return User::active()->orderBy('name')->get();
        }

        return User::active()
            ->where(fn ($query) => $query
                ->whereHas('tags', fn ($tags) => $tags->whereKey($tag->id))
                ->orWhereHas('department.tags', fn ($tags) => $tags->whereKey($tag->id)))
            ->orderBy('name')
            ->get();
    }

    /**
     * Changes the person may see: tags with tags.view, departments with
     * departments.view and people with people.view.
     *
     * @return Collection<int, AccessChange>
     */
    private function recentChanges(User $me): Collection
    {
        $types = array_keys(array_filter(AccessChange::SUBJECTS, fn (string $permission): bool => $me->can($permission)));

        return $types === []
            ? collect()
            : AccessChange::with('user')->whereIn('subject_type', $types)->latest('id')->limit(self::RECENT_CHANGES)->get();
    }

    /**
     * Each person with the permission and the tags it comes from.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, array{person: User, tags: list<string>}>
     */
    private function holders(Collection $people, string $permission): Collection
    {
        $everyone = Tag::everyone();

        return $people
            ->filter(fn (User $person): bool => $person->hasPermission($permission))
            ->map(fn (User $person): array => [
                'person' => $person,
                'tags' => $person->allTags()->push($everyone)->filter(fn (?Tag $tag): bool => $tag?->grants($permission) ?? false)->pluck('name')->unique()->values()->all(),
            ])
            ->values();
    }

    /**
     * "Finance (copy)", or "Finance (copy 2)" when that is taken, within the 40-character limit.
     */
    private function copyName(string $name): string
    {
        for ($number = 1; ; $number++) {
            $suffix = $number === 1 ? ' (copy)' : " (copy {$number})";
            $candidate = mb_substr($name, 0, 40 - mb_strlen($suffix)).$suffix;
            if (! Tag::where('name', $candidate)->exists()) {
                return $candidate;
            }
        }
    }

    /**
     * @return array{name: string, description: ?string, permissions: list<string>}
     */
    private function validated(Request $request, ?Tag $tag = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique(Tag::class)->ignore($tag)],
            'description' => ['nullable', 'string', 'max:160'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(PagePermissions::all()))],
        ]);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => PagePermissions::normalize($data['permissions'] ?? []),
        ];
    }
}
