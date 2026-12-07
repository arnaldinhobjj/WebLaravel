<?php

namespace App\Http\Controllers;

use App\Models\Risk;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The risk register: a likelihood × impact grid of open risks, the list
 * worst first, and each risk's reviews.
 */
class RiskController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Risk::TABS) ? $chosen : 'open';
        $cell = preg_match('/^([1-5])x([1-5])$/', (string) $request->string('cell'), $match) ? [(int) $match[1], (int) $match[2]] : null;
        $category = array_key_exists($chosen = (string) $request->string('category'), Risk::CATEGORIES) ? $chosen : '';

        $filtered = fn (): Builder => Risk::query()->when($category !== '', fn (Builder $query) => $query->where('category', $category));

        return view('risks.index', [
            'risks' => $filtered()->inTab($tab, $me)
                ->when($cell !== null, fn (Builder $query) => $query->where('likelihood', $cell[0])->where('impact', $cell[1]))
                ->with('owner')->get()
                ->sortBy([fn (Risk $a, Risk $b): int => $b->score() <=> $a->score(), ['title', 'asc']]),
            'grid' => $filtered()->where('status', 'open')->selectRaw('likelihood, impact, count(*) as total')->groupBy('likelihood', 'impact')->get()
                ->mapWithKeys(fn (Risk $row): array => ["{$row->likelihood}x{$row->impact}" => (int) $row->total]),
            'counts' => collect(Risk::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key, $me)->count()),
            'tab' => $tab,
            'cell' => $cell,
            'category' => $category,
        ]);
    }

    public function show(Risk $risk): View
    {
        $me = CurrentUser::get();

        return view('risks.show', [
            'risk' => $risk->load(['owner', 'reviews.user', 'correctiveActions.owner', 'correctiveActions.doneBy']),
            'me' => $me,
            'canManage' => $me->hasPermission('risks.edit'),
            'people' => $me->hasPermission('risks.edit') ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(): View
    {
        return view('risks.form', ['risk' => new Risk(['likelihood' => 3, 'impact' => 3, 'review_on' => today()->addMonths(3)]), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $risk = Risk::create($this->validated($request) + ['status' => 'open']);

        return redirect()->route('risks.show', $risk)->with('status', "Added the risk, scored {$risk->score()}.");
    }

    public function edit(Risk $risk): View
    {
        return view('risks.form', ['risk' => $risk, 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, Risk $risk): RedirectResponse
    {
        $risk->update($this->validated($request));

        return redirect()->route('risks.show', $risk)->with('status', 'Saved.');
    }

    /**
     * Scores it again, with a note and the next review date.
     */
    public function review(Request $request, Risk $risk): RedirectResponse
    {
        abort_unless($risk->status === 'open', 403);
        $data = $request->validate([
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'note' => ['nullable', 'string', 'max:500'],
            'review_on' => ['nullable', 'date', 'after:today'],
        ], ['review_on.after' => 'The next review has to be after today.']);

        $before = $risk->score();
        $risk->review(CurrentUser::get(), (int) $data['likelihood'], (int) $data['impact'], $data['note'] ?? null, $data['review_on'] ?? null);

        return redirect()->route('risks.show', $risk)->with('status', $risk->score() === $before ? "Reviewed; still {$before}." : "Reviewed; the score went from {$before} to {$risk->score()}.");
    }

    public function close(Risk $risk): RedirectResponse
    {
        $closing = $risk->status === 'open';
        $risk->update(['status' => $closing ? 'closed' : 'open', 'closed_at' => $closing ? now() : null]);

        return redirect()->route('risks.show', $risk)->with('status', $closing ? 'Closed the risk.' : 'Reopened the risk.');
    }

    public function destroy(Risk $risk): RedirectResponse
    {
        $risk->delete();

        return redirect()->route('risks.index')->with('status', "Removed “{$risk->title}”.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', Rule::in(array_keys(Risk::CATEGORIES))],
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'mitigation' => ['nullable', 'string', 'max:5000'],
            'review_on' => ['nullable', 'date'],
        ]) + ['description' => null, 'owner_id' => null, 'mitigation' => null, 'review_on' => null];
    }
}
