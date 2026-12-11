<?php

namespace App\Http\Controllers;

use App\Models\Substance;
use App\Models\User;
use App\Support\Attachables;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The hazardous substances (COSHH) register: what is kept on site, its
 * hazards and handling, and when each assessment is due for review.
 */
class SubstanceController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Substance::TABS) ? $chosen : 'current';
        $term = trim((string) $request->string('q'));
        $hazard = array_key_exists($picked = (string) $request->string('hazard'), Substance::HAZARDS) ? $picked : null;
        $filtered = fn (): Builder => Substance::query()
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])->orWhereRaw('lower(stored_at) like ? escape \'!\'', [$like])->orWhereRaw('lower(supplier) like ? escape \'!\'', [$like]));
            })
            ->when($hazard !== null, fn (Builder $query) => $query->where('hazards', 'like', '%"'.$hazard.'"%'));

        return view('substances.index', [
            'substances' => $filtered()->inTab($tab)
                ->when($tab === 'review', fn (Builder $query) => $query->orderByRaw('reviewed_on is not null')->orderBy('reviewed_on'), fn (Builder $query) => $query->orderBy('name'))
                ->paginate(50)->withQueryString(),
            'counts' => collect(Substance::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'term' => $term,
            'hazard' => $hazard,
        ]);
    }

    public function create(): View
    {
        return view('substances.form', ['substance' => new Substance(['hazards' => [], 'reviewed_on' => today()]), 'people' => $this->people()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $substance = Substance::create($this->validated($request));

        return redirect()->route('substances.show', $substance)->with('status', "Added {$substance->name}. Attach its safety data sheet below.");
    }

    public function show(Substance $substance): View
    {
        return view('substances.show', ['substance' => $substance->load('owner'), 'sheets' => Attachables::filesFor('substance', $substance->id)]);
    }

    public function edit(Substance $substance): View
    {
        return view('substances.form', ['substance' => $substance, 'people' => $this->people()]);
    }

    public function update(Request $request, Substance $substance): RedirectResponse
    {
        $substance->update($this->validated($request));

        return redirect()->route('substances.show', $substance)->with('status', "Saved {$substance->name}.");
    }

    /**
     * The assessment and data sheet were checked today and still hold.
     */
    public function reviewed(Substance $substance): RedirectResponse
    {
        abort_if($substance->archived_at !== null, 422, 'That substance is no longer kept.');
        $substance->update(['reviewed_on' => today()]);

        return back()->with('status', "Marked {$substance->name} as reviewed today. Next review by {$substance->reviewDueOn()->format('j M Y')}.");
    }

    /**
     * No longer kept on site, or back again.
     */
    public function archive(Substance $substance): RedirectResponse
    {
        $substance->update(['archived_at' => $substance->archived_at === null ? now() : null]);

        return back()->with('status', $substance->archived_at === null ? "{$substance->name} is back in use." : "{$substance->name} is marked as no longer kept.");
    }

    public function destroy(Substance $substance): RedirectResponse
    {
        Attachables::filesFor('substance', $substance->id)->each->delete();
        $substance->delete();

        return redirect()->route('substances.index')->with('status', "Deleted {$substance->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'hazards' => ['required', 'array', 'min:1'],
            'hazards.*' => ['string', 'distinct', Rule::in(array_keys(Substance::HAZARDS))],
            'stored_at' => ['required', 'string', 'max:120'],
            'quantity' => ['nullable', 'string', 'max:60'],
            'used_for' => ['nullable', 'string', 'max:200'],
            'controls' => ['nullable', 'string', 'max:2000'],
            'first_aid' => ['nullable', 'string', 'max:2000'],
            'reviewed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'hazards.required' => 'Tick at least one hazard; anything without one doesn’t belong in this register.',
            'reviewed_on.before_or_equal' => 'The review date can’t be in the future.',
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
