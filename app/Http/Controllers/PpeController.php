<?php

namespace App\Http\Controllers;

use App\Models\PpeIssue;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The PPE log: what protective equipment each person has, and what is due
 * for replacement.
 */
class PpeController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), PpeIssue::TABS) ? $chosen : 'due';
        $term = trim((string) $request->string('q'));
        $filtered = fn (): Builder => PpeIssue::query()->when($term !== '', fn (Builder $query) => $query->whereHas(
            'person', fn (Builder $person) => $person->whereRaw('lower(name) like ? escape \'!\'', [Like::contains(mb_strtolower($term))])
        ));

        return view('ppe.index', [
            'issues' => $filtered()->inTab($tab)->with('person')
                ->when($tab === 'due', fn (Builder $query) => $query->orderBy('replace_by'), fn (Builder $query) => $query->latest('issued_on')->latest('id'))
                ->paginate(50)->withQueryString(),
            'counts' => collect(PpeIssue::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'term' => $term,
            'people' => $this->people(),
        ]);
    }

    /**
     * Everything a person has been given. People can always see their own.
     */
    public function person(User $person): View
    {
        $me = CurrentUser::get();
        abort_unless($person->id === $me->id || $me->hasPermission('ppe.view'), 403);

        $issues = PpeIssue::where('user_id', $person->id)->with('issuedBy')->latest('issued_on')->latest('id')->get();

        return view('ppe.person', [
            'person' => $person,
            'current' => $issues->whereNull('returned_on')->values(),
            'returned' => $issues->whereNotNull('returned_on')->values(),
            'people' => $me->hasPermission('ppe.create') ? $this->people() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'kind' => ['required', Rule::in(array_keys(PpeIssue::KINDS))],
            'description' => ['nullable', 'string', 'max:80'],
            'size' => ['nullable', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'replace_by' => ['nullable', 'date', 'after:issued_on'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['issued_on.before_or_equal' => 'The issue date can’t be in the future.', 'replace_by.after' => 'Replace it after it was issued.']);

        $data['replace_by'] ??= PpeIssue::suggestedReplaceBy($data['kind'], CarbonImmutable::parse($data['issued_on']))?->toDateString();
        $issue = PpeIssue::create($data + ['issued_by_id' => CurrentUser::get()->id]);

        return redirect()->to($this->backTo($request))->with('status', "Issued {$issue->label()} to {$issue->person->name}.");
    }

    public function returned(Request $request, PpeIssue $issue): RedirectResponse
    {
        abort_if($issue->returned_on !== null, 422, 'That has already come back.');
        $issue->update(['returned_on' => today()]);

        return redirect()->to($this->backTo($request))->with('status', "{$issue->label()} handed back by {$issue->person->name}.");
    }

    /**
     * Take the old one back and give a new one of the same.
     */
    public function replace(Request $request, PpeIssue $issue): RedirectResponse
    {
        abort_if($issue->returned_on !== null, 422, 'That has already come back.');
        $issue->update(['returned_on' => today()]);
        $new = PpeIssue::create([
            'user_id' => $issue->user_id, 'kind' => $issue->kind, 'description' => $issue->description, 'size' => $issue->size, 'quantity' => $issue->quantity,
            'issued_on' => today(), 'replace_by' => PpeIssue::suggestedReplaceBy($issue->kind, today()), 'issued_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->to($this->backTo($request))->with('status', "Replaced {$new->label()} for {$issue->person->name}"
            .($new->replace_by ? "; next due {$new->replace_by->format('j M Y')}." : '.'));
    }

    public function destroy(Request $request, PpeIssue $issue): RedirectResponse
    {
        $issue->delete();

        return redirect()->to($this->backTo($request))->with('status', 'Removed from the log.');
    }

    /**
     * Back to the person's page when the form came from there.
     */
    private function backTo(Request $request): string
    {
        $person = $request->integer('back_to_person');

        return $person > 0 ? route('ppe.person', $person) : route('ppe.index', array_filter(['tab' => $request->input('back_to_tab')]));
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
