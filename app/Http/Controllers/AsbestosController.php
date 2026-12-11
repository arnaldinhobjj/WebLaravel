<?php

namespace App\Http\Controllers;

use App\Models\AsbestosItem;
use App\Models\Building;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The asbestos register: where asbestos-containing materials are, how risky
 * they are, and re-inspections of their condition.
 */
class AsbestosController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in place', 'removed' => 'Removed'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $items = AsbestosItem::with(['building', 'lastInspection'])
            ->when($tab === 'removed', fn ($query) => $query->whereNotNull('removed_on'), fn ($query) => $query->inPlace())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(material) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inPlace = $tab === 'removed' ? collect() : $items;
        $order = ['damaged' => 0, 'overdue' => 1, 'due' => 2, 'ok' => 3, 'removed' => 4];
        if ($tab === 'attention') {
            $items = $items->filter(fn (AsbestosItem $item): bool => $item->status() !== 'ok')
                ->sortBy(fn (AsbestosItem $item): string => $order[$item->status()].$item->nextDueOn()->format('Ymd'))->values();
        }

        return view('asbestos.index', [
            'tab' => $tab,
            'search' => $search,
            'items' => $items,
            'counts' => $tab === 'removed' ? null : $inPlace->countBy(fn (AsbestosItem $item): string => $item->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(AsbestosItem $item): View
    {
        return view('asbestos.show', ['item' => $item->load(['building', 'lastInspection', 'inspections']), 'buildings' => Building::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = AsbestosItem::create($this->validated($request));

        return redirect()->route('asbestos.show', $item)->with('status', "Added {$item->reference} to the register.");
    }

    public function update(Request $request, AsbestosItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        return redirect()->route('asbestos.show', $item)->with('status', 'Saved.');
    }

    /**
     * Mark it removed by a licensed contractor (it stays on file), or undo that.
     */
    public function remove(Request $request, AsbestosItem $item): RedirectResponse
    {
        if ($item->removed_on !== null) {
            $item->update(['removed_on' => null]);

            return redirect()->route('asbestos.show', $item)->with('status', "{$item->reference} is back on the register.");
        }

        $data = $request->validateWithBag('removal', ['removed_on' => ['required', 'date', 'before_or_equal:today']], ['removed_on.before_or_equal' => 'The removal can’t be in the future.']);
        $item->update(['removed_on' => $data['removed_on']]);

        return redirect()->route('asbestos.show', $item)->with('status', "{$item->reference} marked as removed.");
    }

    public function storeInspection(Request $request, AsbestosItem $item): RedirectResponse
    {
        abort_if($item->removed_on !== null, 422, 'That material has been removed.');
        $data = $request->validateWithBag('inspection', [
            'inspected_on' => ['required', 'date', 'before_or_equal:today'],
            'condition' => ['required', Rule::in(array_keys(AsbestosItem::CONDITIONS))],
            'inspected_by' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300', Rule::requiredIf(in_array($request->input('condition'), ['poor', 'damaged'], true))],
        ], [
            'inspected_on.before_or_equal' => 'The inspection can’t be in the future.',
            'note.required' => 'Say what’s wrong and what is being done.',
        ]);

        $item->inspections()->create($data + ['user_id' => CurrentUser::get()->id]);
        $item->load('lastInspection');

        return redirect()->route('asbestos.show', $item)->with('status', $item->status() === 'damaged'
            ? "{$item->reference} is in {$data['condition']} condition. Keep people away and get a licensed contractor to look at it."
            : "Inspection saved. Next one due {$item->nextDueOn()->format('j M Y')}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AsbestosItem $item = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('item', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(AsbestosItem::class, 'reference')->ignore($item)],
            'material' => ['required', 'string', 'max:120'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'identified' => ['required', Rule::in(array_keys(AsbestosItem::IDENTIFIED))],
            'condition' => ['required', Rule::in(array_keys(AsbestosItem::CONDITIONS))],
            'risk' => ['required', Rule::in(array_keys(AsbestosItem::RISKS))],
            'action' => ['nullable', 'string', 'max:160'],
            'reinspect_months' => ['required', 'integer', Rule::in(array_keys(AsbestosItem::REINSPECT_MONTHS))],
        ], [
            'reference.unique' => 'There is already an item with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
        ]);
    }
}
