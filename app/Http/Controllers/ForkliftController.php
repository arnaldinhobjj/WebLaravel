<?php

namespace App\Http\Controllers;

use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Forklifts and other powered trucks: the pre-use check each day before
 * driving, and the operators licensed to drive each kind.
 */
class ForkliftController extends Controller
{
    public const TABS = ['trucks' => 'Trucks', 'operators' => 'Operators', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'trucks';

        $trucks = $tab === 'operators' ? collect() : Forklift::with(['warehouse', 'lastCheck.user'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->orderBy('reference')->get();
        $operators = ForkliftOperator::with('user')->get()->sortBy(fn (ForkliftOperator $operator): string => $operator->expires_on->format('Ymd'))->values();

        $order = ['failed' => 0, 'unchecked' => 1, 'ok' => 2, 'retired' => 3];

        return view('forklifts.index', [
            'tab' => $tab,
            'trucks' => $trucks->sortBy(fn (Forklift $truck): string => $order[$truck->status()].$truck->reference)->values(),
            'operators' => $operators,
            'counts' => $tab === 'trucks' ? $trucks->countBy(fn (Forklift $truck): string => $truck->status()) : null,
            'licencesDue' => $operators->filter(fn (ForkliftOperator $operator): bool => $operator->status() !== 'ok')->count(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'people' => $tab === 'operators' && CurrentUser::get()->can('forklifts.edit') ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(Forklift $forklift): View
    {
        $forklift->load(['warehouse', 'lastCheck', 'checks' => fn ($query) => $query->with('user')->limit(60)]);
        $licence = ForkliftOperator::where('user_id', CurrentUser::get()->id)->first();

        return view('forklifts.show', [
            'forklift' => $forklift,
            'licence' => $licence,
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $forklift = Forklift::create($this->validated($request));

        return redirect()->route('forklifts.show', $forklift)->with('status', "Added {$forklift->reference}.");
    }

    public function update(Request $request, Forklift $forklift): RedirectResponse
    {
        $forklift->update($this->validated($request, $forklift));

        return redirect()->route('forklifts.show', $forklift)->with('status', 'Saved.');
    }

    public function retire(Forklift $forklift): RedirectResponse
    {
        $retiring = $forklift->retired_on === null;
        $forklift->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('forklifts.show', $forklift)->with('status', $retiring ? "{$forklift->reference} retired." : "{$forklift->reference} is back in use.");
    }

    /**
     * The pre-use check. Only someone licensed for this kind of truck may
     * do it, since they are about to drive it. Anything not ticked fails
     * the check and takes the truck off until a check passes.
     */
    public function storeCheck(Request $request, Forklift $forklift): RedirectResponse
    {
        abort_if($forklift->retired_on !== null, 422, 'That truck has been retired.');
        $me = CurrentUser::get();
        $licence = ForkliftOperator::where('user_id', $me->id)->first();
        if ($licence === null || ! $licence->mayDrive($forklift->kind)) {
            throw ValidationException::withMessages(['operator' => match (true) {
                $licence === null => 'You don’t hold a licence to drive forklifts here, so you can’t check one out for use.',
                $licence->status() === 'expired' => 'Your licence ran out on '.$licence->expires_on->format('j M Y').'. Book a refresher before you drive.',
                default => 'Your licence doesn’t cover a '.Str::lower(Forklift::KINDS[$forklift->kind] ?? $forklift->kind).'.',
            }])->errorBag('check');
        }

        $lastHours = (int) $forklift->checks()->whereNotNull('hours')->value('hours');
        $data = $request->validateWithBag('check', [
            'ok' => ['nullable', 'array'],
            'ok.*' => ['string', Rule::in(array_keys(Forklift::CHECKS))],
            'hours' => ['nullable', 'integer', 'min:'.$lastHours, 'max:999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['hours.min' => "The hour meter read {$lastHours} last time, so it can’t be lower now."]);

        $faults = array_values(array_diff(array_keys(Forklift::CHECKS), $data['ok'] ?? []));
        if ($faults !== [] && trim((string) ($data['notes'] ?? '')) === '') {
            throw ValidationException::withMessages(['notes' => 'Say what is wrong with anything not ticked.'])->errorBag('check');
        }

        $forklift->checks()->create([
            'checked_on' => today(), 'hours' => $data['hours'] ?? null, 'passed' => $faults === [],
            'faults' => $faults, 'notes' => $data['notes'] ?? null, 'user_id' => $me->id,
        ]);

        return redirect()->route('forklifts.show', $forklift)->with('status', $faults === []
            ? "{$forklift->reference} passed its check. Safe to use today."
            : "{$forklift->reference} failed its check. Don’t use it: take the key out, tag it off, and tell whoever looks after the trucks.");
    }

    /**
     * Records training: adds the licence, or renews it for someone who
     * already holds one.
     */
    public function storeOperator(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('operator', [
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'kinds' => ['required', 'array', 'min:1'],
            'kinds.*' => ['string', Rule::in(array_keys(Forklift::KINDS))],
            'certificate' => ['nullable', 'string', 'max:60'],
            'trained_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after:trained_on'],
        ], [
            'kinds.required' => 'Tick at least one kind of truck they are trained on.',
            'trained_on.before_or_equal' => 'Training can’t be in the future.',
            'expires_on.after' => 'The licence has to run out after the training.',
        ]);

        $trainedOn = Carbon::parse($data['trained_on']);
        $operator = ForkliftOperator::updateOrCreate(['user_id' => $data['user_id']], [
            'kinds' => array_values(array_unique($data['kinds'])),
            'certificate' => $data['certificate'] ?? null,
            'trained_on' => $trainedOn,
            'expires_on' => isset($data['expires_on']) ? $data['expires_on'] : $trainedOn->copy()->addYears(ForkliftOperator::REFRESHER_YEARS),
        ]);

        return redirect()->route('forklifts.index', ['tab' => 'operators'])->with('status', ($operator->wasRecentlyCreated ? 'Licence recorded for ' : 'Licence renewed for ').$operator->user->name.'.');
    }

    public function destroyOperator(ForkliftOperator $operator): RedirectResponse
    {
        $operator->delete();

        return redirect()->route('forklifts.index', ['tab' => 'operators'])->with('status', 'Licence removed for '.$operator->user->name.'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Forklift $forklift = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('truck', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/', Rule::unique(Forklift::class, 'reference')->ignore($forklift)],
            'kind' => ['required', Rule::in(array_keys(Forklift::KINDS))],
            'make_model' => ['nullable', 'string', 'max:80'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists(Warehouse::class, 'id')],
        ], [
            'reference.unique' => 'There is already a truck with that reference.',
            'reference.regex' => 'Use letters, numbers, spaces and dashes only.',
        ]);
    }
}
