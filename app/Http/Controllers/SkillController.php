<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserSkill;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The skills matrix: who can do what, and which skills too few people
 * can do on their own.
 */
class SkillController extends Controller
{
    public function index(Request $request): View
    {
        $department = (string) $request->string('department');
        $category = (string) $request->string('category');
        $me = CurrentUser::get();

        $skills = Skill::query()->when($category !== '', fn (Builder $query) => $query->where('category', $category))
            ->orderBy('category')->orderBy('name')->get();
        $people = User::with('department:id,name')
            ->when(ctype_digit($department), fn (Builder $query) => $query->where('department_id', (int) $department))
            ->orderBy('name')->paginate(50, ['id', 'name', 'username', 'department_id', 'manager_id'])->withQueryString();
        $ratings = UserSkill::whereIn('user_id', $people->pluck('id'))->whereIn('skill_id', $skills->pluck('id'))->get()
            ->keyBy(fn (UserSkill $rating): string => "{$rating->user_id}-{$rating->skill_id}");

        return view('skills.index', [
            'skills' => $skills,
            'people' => $people,
            'ratings' => $ratings,
            'cover' => $this->cover($skills->pluck('id')->all()),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'categories' => Skill::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'department' => $department,
            'category' => $category,
            'mayEdit' => $me->can('skills.edit'),
            'me' => $me,
        ]);
    }

    public function storeSkill(Request $request): RedirectResponse
    {
        $skill = Skill::create($this->validatedSkill($request));

        return redirect()->route('skills.index')->with('status', "Added the skill {$skill->name}.");
    }

    public function updateSkill(Request $request, Skill $skill): RedirectResponse
    {
        $skill->update($this->validatedSkill($request, $skill));

        return redirect()->route('skills.index')->with('status', "Saved {$skill->name}.");
    }

    public function destroySkill(Skill $skill): RedirectResponse
    {
        $skill->delete();

        return redirect()->route('skills.index')->with('status', "Deleted the skill {$skill->name} and everyone’s ratings for it.");
    }

    /**
     * One person's skills, with a form for whoever may rate them.
     */
    public function person(User $person): View
    {
        $me = CurrentUser::get();

        return view('skills.person', [
            'person' => $person,
            'skills' => Skill::orderBy('category')->orderBy('name')->get(),
            'ratings' => UserSkill::whereBelongsTo($person)->with('assessedBy:id,name')->get()->keyBy('skill_id'),
            'mayRate' => Skill::mayBeRatedBy($person, $me),
        ]);
    }

    /**
     * Saves a person's levels. Blank removes a rating; an unchanged level
     * keeps who rated it and when.
     */
    public function savePerson(Request $request, User $person): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless(Skill::mayBeRatedBy($person, $me), 403);
        $data = $request->validate([
            'levels' => ['array'],
            'levels.*' => ['nullable', 'integer', Rule::in(array_keys(Skill::LEVELS))],
        ]);
        $levels = collect($data['levels'] ?? [])->filter(fn ($level, $skillId): bool => ctype_digit((string) $skillId));
        $known = Skill::whereIn('id', $levels->keys())->pluck('id')->all();

        $changed = DB::connection((new UserSkill)->getConnectionName())->transaction(function () use ($person, $me, $levels, $known): int {
            $changed = 0;
            $existing = UserSkill::whereBelongsTo($person)->get()->keyBy('skill_id');
            foreach ($levels->only($known) as $skillId => $level) {
                $current = $existing->get((int) $skillId);
                if ($level === null || $level === '') {
                    $changed += $current?->delete() ? 1 : 0;
                } elseif ($current?->level !== (int) $level) {
                    UserSkill::updateOrCreate(['user_id' => $person->id, 'skill_id' => (int) $skillId], ['level' => (int) $level, 'assessed_by_id' => $me->id, 'assessed_on' => today()]);
                    $changed++;
                }
            }

            return $changed;
        });

        return redirect()->route('skills.person', $person)->with('status', $changed === 0 ? 'Nothing changed.' : "Saved {$changed} ".str('change')->plural($changed).'.');
    }

    /**
     * How many people can do each skill on their own, across everyone.
     *
     * @param  list<int>  $skillIds
     * @return array<int, int>
     */
    private function cover(array $skillIds): array
    {
        $counts = UserSkill::whereIn('skill_id', $skillIds)->where('level', '>=', Skill::COVER_LEVEL)
            ->selectRaw('skill_id, count(*) as people')->groupBy('skill_id')->pluck('people', 'skill_id');

        return collect($skillIds)->mapWithKeys(fn (int $id): array => [$id => (int) ($counts[$id] ?? 0)])->all();
    }

    /**
     * @return array{name: string, category: ?string, description: ?string}
     */
    private function validatedSkill(Request $request, ?Skill $skill = null): array
    {
        $data = $request->validateWithBag('skill', [
            'name' => ['required', 'string', 'max:80', Rule::unique(Skill::class)->ignore($skill)],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
        ], ['name.unique' => 'There is already a skill with that name.']);

        return ['name' => trim($data['name']), 'category' => filled($data['category'] ?? null) ? trim($data['category']) : null, 'description' => $data['description'] ?? null];
    }
}
