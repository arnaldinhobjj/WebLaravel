<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Tag;
use App\Models\User;
use App\Services\OrgChart;
use App\Support\AccessGuard;
use App\Support\AccessLog;
use App\Support\AccountAlerts;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\Invitations;
use App\Support\PagePermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Adding people and changing their department, extra tags and password.
 */
class PersonController extends Controller
{
    public function create(): View
    {
        return view('tags.person-form', $this->formData(new User));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $invite = ! isset($data['attributes']['password']);
        // Nobody knows this password: the invite lets them choose their own.
        $person = User::create($data['attributes'] + ['password' => Str::random(40)]);
        $person->tags()->sync($data['tags']);
        AccessLog::record('created', $person, AccessLog::tagChanges([], $data['tags']));

        if ($invite) {
            if (! app(Invitations::class)->send($person, CurrentUser::get())) {
                return redirect()->route('people.edit', $person)->with('status', "{$person->name} added, but the invite email couldn’t be sent. Try “Send invite email” again later.");
            }

            return redirect()->route('tags.index')->with('status', "{$person->name} added. We’ve emailed {$person->email} an invite to choose a password; it works for a week.");
        }

        return redirect()->route('tags.index')->with('status', "{$person->name} added. They can sign in as {$person->email}.");
    }

    public function edit(User $person): View
    {
        return view('tags.person-form', $this->formData($person));
    }

    public function update(Request $request, User $person, AccountAlerts $alerts): RedirectResponse
    {
        $data = $this->validated($request, $person);
        $me = CurrentUser::get();
        $changesSignIn = isset($data['attributes']['password']) || $data['attributes']['email'] !== $person->email;
        if ($changesSignIn && ! AccountAlerts::mayChangeSignIn($me, $person)) {
            throw ValidationException::withMessages([isset($data['attributes']['password']) ? 'password' : 'email' => AccountAlerts::REFUSED]);
        }
        $oldEmail = $person->email;

        AccessGuard::keepAManager(function () use ($person, $data) {
            $tagsBefore = $person->tags()->pluck('tags.id')->map(fn ($id): int => (int) $id)->all();
            $person->fill($data['attributes']);
            $details = $this->describeChanges($person);
            if ($person->isDirty('password')) {
                // Remember-me cookies stop working; open sessions end through AuthenticateSession.
                $person->setRememberToken(Str::random(60));
            }
            $person->save();
            $person->tags()->sync($data['tags']);

            $details = [...$details, ...AccessLog::tagChanges($tagsBefore, $data['tags'])];
            if ($details !== []) {
                AccessLog::record('updated', $person, $details);
            }
        }, 'tags');

        if ($me->isNot($person)) {
            if (isset($data['attributes']['password'])) {
                $alerts->send($person, 'set a new password for your account', $me);
            }
            if ($person->email !== $oldEmail) {
                $alerts->send($person->replicate()->forceFill(['email' => $oldEmail]), "changed your account’s email to {$person->email}", $me);
            }
        }

        return redirect()->route('tags.index')->with('status', "{$person->name} saved.");
    }

    /**
     * Everyone, active or not, with their tags and what they can do, for
     * access reviews.
     */
    public function export(): StreamedResponse
    {
        $people = User::withPermissionsLoaded(User::with(['tags', 'department.tags'])->orderBy('name')->get());

        return response()->streamDownload(function () use ($people) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Username', 'Job title', 'Department', 'Department tags', 'Extra tags', 'Account', 'Last signed in', 'Can (with the Everyone tag)'], escape: '');
            foreach ($people as $person) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $person->name,
                    $person->email,
                    $person->username,
                    $person->job_title,
                    $person->department?->name,
                    $person->department?->tags->pluck('name')->join(', '),
                    $person->tags->pluck('name')->join(', '),
                    $person->isActive() ? 'Active' : 'Deactivated '.$person->deactivated_at->toDateString(),
                    $person->last_login_at?->format('Y-m-d H:i') ?? 'Never',
                    collect(PagePermissions::summary($person->permissions()))->map(fn (array $abilities, string $page): string => $page.': '.implode(', ', $abilities))->join(' · '),
                ]), escape: '');
            }
            fclose($out);
        }, 'people-and-access-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(User $person): array
    {
        return [
            'person' => $person,
            'departments' => Department::with('tags')->orderBy('name')->get(),
            'tags' => Tag::assignable()->orderBy('name')->get(),
            // Deactivated people aren't offered, unless they are already this person's manager.
            'managers' => User::whereKeyNot($person->id ?? 0)
                ->where(fn ($query) => $query->whereNull('deactivated_at')->orWhere('id', $person->manager_id ?? 0))
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    /**
     * One line per changed detail, for the history on the Tags page. The new
     * password itself is never written down.
     *
     * @return list<string>
     */
    private function describeChanges(User $person): array
    {
        $labels = ['name' => 'Name', 'email' => 'Email', 'job_title' => 'Job title', 'started_on' => 'Start date'];
        $lines = [];
        foreach ($labels as $attribute => $label) {
            if ($person->isDirty($attribute)) {
                $lines[] = "{$label} changed";
            }
        }
        if ($person->isDirty('department_id')) {
            $lines[] = 'Department: '.(Department::find($person->department_id)?->name ?? 'none');
        }
        if ($person->isDirty('manager_id')) {
            $lines[] = 'Reports to: '.(User::find($person->manager_id)?->name ?? 'nobody');
        }
        if ($person->isDirty('password')) {
            $lines[] = 'Password changed';
        }

        return $lines;
    }

    /**
     * @return array{attributes: array<string, mixed>, tags: list<int>}
     */
    private function validated(Request $request, ?User $person = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class)->ignore($person)],
            'job_title' => ['nullable', 'string', 'max:80'],
            'started_on' => ['nullable', 'date', 'before_or_equal:'.today()->addYear()->toDateString()],
            'manager_id' => ['nullable', 'integer', Rule::exists(User::class, 'id'), Rule::notIn(array_filter([$person?->id]))],
            'department_id' => ['nullable', 'integer', Rule::exists(Department::class, 'id')],
            'tags' => ['array'],
            'tags.*' => ['integer', Rule::exists(Tag::class, 'id')->where('is_everyone', false)],
            'password' => ['nullable', 'string', Password::defaults()],
        ], ['manager_id.not_in' => 'Someone can’t be their own manager.']);
        if ($person !== null && isset($data['manager_id']) && OrgChart::wouldLoop($person->id, (int) $data['manager_id'])) {
            $manager = User::find($data['manager_id']);
            throw ValidationException::withMessages(['manager_id' => "{$manager->name} already reports to {$person->name}, so can’t be their manager."]);
        }

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'job_title' => $data['job_title'] ?? null,
            'started_on' => $data['started_on'] ?? null,
            'manager_id' => $data['manager_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
        ];
        if (! empty($data['password'])) {
            $attributes['password'] = $data['password'];
        }

        return ['attributes' => $attributes, 'tags' => array_map('intval', $data['tags'] ?? [])];
    }
}
