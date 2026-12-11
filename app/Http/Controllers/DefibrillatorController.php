<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Defibrillator;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Defibrillators: where they are, the weekly ready checks and the pad and
 * battery expiry dates.
 */
class DefibrillatorController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    /**
     * Those who look after the defibrillators start on what needs attention;
     * everyone else starts on the full list, to find the nearest one.
     */
    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : ($request->user()->can('defibrillators.edit') ? 'attention' : 'all');
        $search = trim((string) $request->query('q', ''));

        $defibrillators = Defibrillator::with(['building', 'lastCheck'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $defibrillators;
        $order = ['failed' => 0, 'expired' => 1, 'never' => 2, 'overdue' => 3, 'expiring' => 4, 'ok' => 5, 'retired' => 6];
        if ($tab === 'attention') {
            $defibrillators = $defibrillators->filter(fn (Defibrillator $defibrillator): bool => $defibrillator->status() !== 'ok')
                ->sortBy(fn (Defibrillator $defibrillator): string => $order[$defibrillator->status()].$defibrillator->reference)->values();
        }

        return view('defibrillators.index', [
            'tab' => $tab,
            'search' => $search,
            'defibrillators' => $defibrillators,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (Defibrillator $defibrillator): string => $defibrillator->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Defibrillator $defibrillator): View
    {
        return view('defibrillators.show', [
            'defibrillator' => $defibrillator->load(['building', 'lastCheck', 'checks.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $defibrillator = Defibrillator::create($this->validated($request));

        return redirect()->route('defibrillators.show', $defibrillator)->with('status', "Added {$defibrillator->reference}. Check it to start its record.");
    }

    public function update(Request $request, Defibrillator $defibrillator): RedirectResponse
    {
        $defibrillator->update($this->validated($request, $defibrillator));

        return redirect()->route('defibrillators.show', $defibrillator)->with('status', 'Saved.');
    }

    public function retire(Defibrillator $defibrillator): RedirectResponse
    {
        $retiring = $defibrillator->retired_on === null;
        $defibrillator->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('defibrillators.show', $defibrillator)->with('status', $retiring ? "{$defibrillator->reference} retired." : "{$defibrillator->reference} is back in use.");
    }

    /**
     * A weekly check: every point that holds is ticked; any left unticked
     * fails it. New pads or a new battery fitted at the check update their
     * expiry dates.
     */
    public function storeCheck(Request $request, Defibrillator $defibrillator): RedirectResponse
    {
        abort_if($defibrillator->retired_on !== null, 422, 'That defibrillator has been retired.');
        $data = $request->validateWithBag('check', [
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'ok' => ['array'],
            'ok.*' => ['string', Rule::in(array_keys(Defibrillator::CHECKS))],
            'notes' => ['nullable', 'string', 'max:300'],
            'pads_expire_on' => ['nullable', 'date', 'after:today'],
            'battery_expires_on' => ['nullable', 'date', 'after:today'],
        ], [
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'pads_expire_on.after' => 'New pads should expire in the future.',
            'battery_expires_on.after' => 'A new battery should expire in the future.',
        ]);

        $faults = array_values(array_diff(array_keys(Defibrillator::CHECKS), $data['ok'] ?? []));
        if ($faults !== [] && trim((string) ($data['notes'] ?? '')) === '') {
            return back()->withInput()->withErrors(['notes' => 'Say what is wrong with it.'], 'check');
        }

        DB::connection($defibrillator->getConnectionName())->transaction(function () use ($defibrillator, $data, $faults): void {
            $defibrillator->checks()->create([
                'checked_on' => $data['checked_on'], 'passed' => $faults === [], 'faults' => $faults ?: null,
                'notes' => $data['notes'] ?? null, 'user_id' => CurrentUser::get()->id,
            ]);
            $defibrillator->update(array_filter([
                'pads_expire_on' => $data['pads_expire_on'] ?? null,
                'battery_expires_on' => $data['battery_expires_on'] ?? null,
            ]));
        });

        $defibrillator->refresh();

        return redirect()->route('defibrillators.show', $defibrillator)->with('status', match ($defibrillator->status()) {
            'failed' => "{$defibrillator->reference} failed its check. Put a sign on it pointing to the nearest working one, and get it fixed today.",
            'expired' => $defibrillator->firstExpiry()[0] === 'Pads'
                ? 'Check recorded, but the pads have expired. Fit new pads and record their expiry date.'
                : 'Check recorded, but the battery has expired. Fit a new one and record its expiry date.',
            'overdue' => 'Check recorded. That was more than a week ago, so check it again now.',
            default => "Check recorded. Next check by {$defibrillator->nextCheckOn()->format('j M Y')}.",
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Defibrillator $defibrillator = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference'))), 'outside' => $request->boolean('outside')]);

        return $request->validateWithBag('defibrillator', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(Defibrillator::class, 'reference')->ignore($defibrillator)],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:80'],
            'outside' => ['boolean'],
            'pads_expire_on' => ['nullable', 'date'],
            'battery_expires_on' => ['nullable', 'date'],
        ], [
            'reference.unique' => 'There is already a defibrillator with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
            'location.required' => 'Say where it is, so people can find it in a hurry.',
        ]);
    }
}
