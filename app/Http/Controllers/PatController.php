<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\PatAppliance;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The PAT register: portable appliances, their tests and when each is next
 * due. An appliance whose last test failed must not be used.
 */
class PatController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $appliances = PatAppliance::with(['building', 'lastTest'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_at'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(asset_code) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(description) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('asset_code')->get();

        $inUse = $tab === 'retired' ? collect() : $appliances;
        $order = ['failed' => 0, 'overdue' => 1, 'due' => 2, 'ok' => 3, 'retired' => 4];
        if ($tab === 'attention') {
            $appliances = $appliances->filter(fn (PatAppliance $appliance): bool => $appliance->status() !== 'ok')
                ->sortBy(fn (PatAppliance $appliance): string => $order[$appliance->status()].$appliance->nextDueOn()->format('Ymd'))->values();
        }

        return view('pat.index', [
            'tab' => $tab,
            'search' => $search,
            'appliances' => $appliances,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (PatAppliance $appliance): string => $appliance->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(PatAppliance $appliance): View
    {
        return view('pat.show', ['appliance' => $appliance->load(['building', 'lastTest', 'tests']), 'buildings' => Building::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $appliance = PatAppliance::create($data);

        return redirect()->route('pat.show', $appliance)->with('status', "Added {$appliance->asset_code}. Record its first test below.");
    }

    public function update(Request $request, PatAppliance $appliance): RedirectResponse
    {
        $appliance->update($this->validated($request, $appliance));

        return redirect()->route('pat.show', $appliance)->with('status', 'Saved.');
    }

    /**
     * Take an appliance out of service for good (thrown away, or failed and
     * not worth repairing), or bring it back.
     */
    public function retire(PatAppliance $appliance): RedirectResponse
    {
        $appliance->update(['retired_at' => $appliance->retired_at ? null : now()]);

        return redirect()->route('pat.show', $appliance)->with('status', $appliance->retired_at ? "{$appliance->asset_code} retired." : "{$appliance->asset_code} is back on the register.");
    }

    public function storeTest(Request $request, PatAppliance $appliance): RedirectResponse
    {
        abort_if($appliance->retired_at !== null, 422, 'That appliance is retired.');
        $data = $request->validateWithBag('test', [
            'tested_on' => ['required', 'date', 'before_or_equal:today'],
            'passed' => ['required', 'boolean'],
            'tested_by' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300', Rule::requiredIf(! $request->boolean('passed'))],
        ], [
            'tested_on.before_or_equal' => 'The test can’t be in the future.',
            'note.required' => 'Say why it failed.',
        ]);

        $test = $appliance->tests()->create($data + ['user_id' => CurrentUser::get()->id]);

        return redirect()->route('pat.show', $appliance)->with('status', $test->passed
            ? "{$appliance->asset_code} passed. Next test due ".$appliance->fresh('lastTest')->nextDueOn()->format('j M Y').'.'
            : "{$appliance->asset_code} failed. Label it and take it out of use.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?PatAppliance $appliance = null): array
    {
        $request->merge(['asset_code' => Str::upper(trim((string) $request->input('asset_code')))]);

        return $request->validateWithBag('appliance', [
            'asset_code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(PatAppliance::class, 'asset_code')->ignore($appliance)],
            'description' => ['required', 'string', 'max:120'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'retest_months' => ['required', 'integer', Rule::in(array_keys(PatAppliance::RETEST_MONTHS))],
        ], [
            'asset_code.unique' => 'There is already an appliance with that code.',
            'asset_code.regex' => 'Use letters, numbers and dashes only.',
        ]);
    }
}
