<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\LostItem;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Lost property: anyone logs what they found or looks for what they lost;
 * people who edit it give things back or dispose of them after the hold.
 */
class LostItemController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), LostItem::TABS) ? $chosen : 'held';
        $term = trim((string) $request->string('q'));

        $filtered = fn (): Builder => LostItem::query()->when($term !== '', function (Builder $query) use ($term): void {
            $like = Like::contains(mb_strtolower($term));
            $query->where(fn (Builder $match) => $match->whereRaw('lower(description) like ? escape \'!\'', [$like])->orWhereRaw('lower(found_where) like ? escape \'!\'', [$like])
                ->when(preg_match('/^(lp-?)?0*(\d+)$/i', $term, $number) === 1, fn (Builder $byNumber) => $byNumber->orWhere('id', (int) $number[2])));
        });

        return view('lost-property.index', [
            'items' => $filtered()->inTab($tab)->with('building')->latest('found_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(LostItem::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'term' => $term,
        ]);
    }

    public function create(): View
    {
        return view('lost-property.form', ['buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(LostItem::CATEGORIES))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'found_where' => ['nullable', 'string', 'max:120'],
            'found_at' => ['required', 'date', 'before_or_equal:now'],
            'kept_in' => ['nullable', 'string', 'max:80'],
        ], ['found_at.before_or_equal' => 'It can’t be found in the future.']);

        $item = LostItem::create($data + ['logged_by_id' => CurrentUser::get()->id, 'status' => 'held']);

        return redirect()->route('lost-property.show', $item)->with('status', "Logged as {$item->reference()}. Write that on its tag.");
    }

    public function show(LostItem $item): View
    {
        return view('lost-property.show', ['item' => $item->load(['building', 'loggedBy', 'closedBy'])]);
    }

    /**
     * Gives it back to its owner, or disposes of it once the hold is over.
     */
    public function close(Request $request, LostItem $item): RedirectResponse
    {
        abort_unless($item->status === 'held', 403);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['returned', 'disposed'])],
            'returned_to' => ['nullable', 'required_if:outcome,returned', 'string', 'max:120'],
            'outcome_note' => ['nullable', 'string', 'max:200'],
        ], ['returned_to.required_if' => 'Who collected it?']);

        if ($data['outcome'] === 'disposed' && ! $item->isPastHold()) {
            return back()->withErrors(['outcome' => "It has to be kept until {$item->holdEndsOn()->format('j M Y')}."]);
        }

        $item->update([
            'status' => $data['outcome'], 'returned_to' => $data['outcome'] === 'returned' ? $data['returned_to'] : null,
            'outcome_note' => $data['outcome_note'] ?? null, 'closed_by_id' => CurrentUser::get()->id, 'closed_at' => now(),
        ]);

        return redirect()->route('lost-property.show', $item)->with('status', $data['outcome'] === 'returned' ? "{$item->reference()} went back to {$item->returned_to}." : "{$item->reference()} was disposed of.");
    }

    public function destroy(LostItem $item): RedirectResponse
    {
        $item->delete();

        return redirect()->route('lost-property.index')->with('status', "Removed {$item->reference()}.");
    }
}
