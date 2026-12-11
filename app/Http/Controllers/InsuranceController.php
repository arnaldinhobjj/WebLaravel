<?php

namespace App\Http\Controllers;

use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Insurance: each policy's cover, premium and renewal date, and the
 * claims made on it.
 */
class InsuranceController extends Controller
{
    /**
     * Where a claim can go from each status.
     *
     * @var array<string, array{from: list<string>, to: string}>
     */
    private const MOVES = [
        'submit' => ['from' => ['open'], 'to' => 'submitted'],
        'settle' => ['from' => ['submitted'], 'to' => 'settled'],
        'reject' => ['from' => ['submitted'], 'to' => 'rejected'],
        'withdraw' => ['from' => ['open', 'submitted'], 'to' => 'withdrawn'],
    ];

    public function index(): View
    {
        $policies = InsurancePolicy::with('owner')->withCount(['claims as open_claims_count' => fn ($query) => $query->whereIn('status', InsuranceClaim::OPEN_STATUSES)])
            ->orderBy('ends_on')->get();
        $current = $policies->reject->isExpired();

        return view('insurance.index', [
            'current' => $current,
            'expired' => $policies->filter->isExpired()->sortByDesc('ends_on')->values(),
            'premiumCents' => (int) $current->sum('premium_cents'),
            'renewingSoon' => $current->filter->renewsSoon()->count(),
            'claims' => InsuranceClaim::with('policy')->whereIn('status', InsuranceClaim::OPEN_STATUSES)->orderBy('incident_on')->get(),
            'settledThisYearCents' => (int) InsuranceClaim::where('status', 'settled')->whereDate('closed_on', '>=', today()->startOfYear())->sum('settled_cents'),
        ]);
    }

    public function create(): View
    {
        return view('insurance.form', ['policy' => new InsurancePolicy(['kind' => 'property']), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $policy = InsurancePolicy::create($this->validated($request));

        return redirect()->route('insurance.show', $policy)->with('status', "Added the {$policy->label()} policy.");
    }

    public function show(InsurancePolicy $policy): View
    {
        return view('insurance.show', ['policy' => $policy->load(['owner', 'claims' => fn ($query) => $query->orderByDesc('incident_on')])]);
    }

    public function edit(InsurancePolicy $policy): View
    {
        return view('insurance.form', ['policy' => $policy, 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, InsurancePolicy $policy): RedirectResponse
    {
        $policy->update($this->validated($request));

        return redirect()->route('insurance.show', $policy)->with('status', 'Saved.');
    }

    /**
     * Renews for another year from the day it ended, at the new premium.
     */
    public function renew(Request $request, InsurancePolicy $policy): RedirectResponse
    {
        $data = $request->validateWithBag('renew', [
            'ends_on' => ['required', 'date_equals:'.$policy->ends_on->toDateString()],
            'premium' => ['required', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'policy_number' => ['nullable', 'string', 'max:60'],
        ], [
            'ends_on.date_equals' => 'Someone has already recorded this renewal; reload the page.',
            'premium.regex' => 'Give the new premium in pounds, e.g. 4,250.',
        ]);

        $changes = [
            'starts_on' => $policy->ends_on->copy()->addDay()->toDateString(),
            'ends_on' => $policy->ends_on->copy()->addYearNoOverflow()->toDateString(),
            'premium_cents' => PurchaseOrder::parseCents($data['premium']),
        ];
        if (filled($data['policy_number'] ?? null)) {
            $changes['policy_number'] = trim($data['policy_number']);
        }
        $updated = InsurancePolicy::whereKey($policy->id)->whereDate('ends_on', $data['ends_on'])->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'Someone has already recorded this renewal; reload the page.');
        $policy->refresh();

        return redirect()->route('insurance.show', $policy)->with('status', "Renewed until {$policy->ends_on->format('j M Y')} at ".PurchaseOrder::money($policy->premium_cents).'.');
    }

    public function destroy(InsurancePolicy $policy): RedirectResponse
    {
        Attachables::filesFor('insurance_policy', $policy->id)->each->delete();
        $policy->delete();

        return redirect()->route('insurance.index')->with('status', "Removed the {$policy->label()} policy and its claims.");
    }

    public function storeClaim(Request $request, InsurancePolicy $policy): RedirectResponse
    {
        $data = $request->validateWithBag('claim', [
            'incident_on' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:1000'],
            'estimate' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'incident_on.before_or_equal' => 'That day hasn’t come yet.',
            'description.required' => 'Say what happened and what was lost or damaged.',
            'estimate.regex' => 'Give the rough cost in pounds, e.g. 1,500.',
        ]);

        $claim = $policy->claims()->create([
            'incident_on' => $data['incident_on'],
            'description' => trim($data['description']),
            'estimate_cents' => filled($data['estimate'] ?? null) ? PurchaseOrder::parseCents($data['estimate']) : null,
            'status' => 'open',
            'recorded_by_id' => CurrentUser::get()->id,
        ]);
        $belowExcess = $policy->excess_cents !== null && $claim->estimate_cents !== null && $claim->estimate_cents <= $policy->excess_cents;

        return redirect()->route('insurance.show', $policy)->with('status', 'Recorded the claim.'.($belowExcess ? ' The estimate is within the '.PurchaseOrder::money($policy->excess_cents).' excess.' : ''));
    }

    public function updateClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $move = (string) $request->input('move');
        abort_unless(array_key_exists($move, self::MOVES), 422);
        abort_unless(in_array($claim->status, self::MOVES[$move]['from'], true), 409, 'This claim has moved on; reload the page.');
        $data = $request->validateWithBag('claim'.$claim->id, [
            'claim_reference' => [Rule::requiredIf($move === 'submit'), 'nullable', 'string', 'max:60'],
            'submitted_on' => [Rule::requiredIf($move === 'submit'), 'nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.$claim->incident_on->toDateString()],
            'settled' => [Rule::requiredIf($move === 'settle'), 'nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'outcome_note' => [Rule::requiredIf($move === 'reject'), 'nullable', 'string', 'max:500'],
        ], [
            'claim_reference.required' => 'Give the insurer’s claim number.',
            'submitted_on.before_or_equal' => 'That day hasn’t come yet.',
            'submitted_on.after_or_equal' => 'It can’t be made before the incident.',
            'settled.required' => 'Give how much the insurer paid.',
            'settled.regex' => 'Give the amount in pounds, e.g. 1,250.',
            'outcome_note.required' => 'Say why the insurer turned it down.',
        ]);

        $changes = match ($move) {
            'submit' => ['claim_reference' => trim($data['claim_reference']), 'submitted_on' => $data['submitted_on']],
            'settle' => ['settled_cents' => PurchaseOrder::parseCents($data['settled']), 'closed_on' => today()],
            'reject' => ['outcome_note' => trim($data['outcome_note']), 'closed_on' => today()],
            'withdraw' => ['closed_on' => today(), 'outcome_note' => filled($data['outcome_note'] ?? null) ? trim($data['outcome_note']) : null],
        };
        $changes['status'] = self::MOVES[$move]['to'];
        $updated = InsuranceClaim::whereKey($claim->id)->where('status', $claim->status)->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This claim has moved on; reload the page.');

        return redirect()->route('insurance.show', $claim->insurance_policy_id)->with('status', match ($move) {
            'submit' => 'Marked as made to the insurer.',
            'settle' => 'Settled for '.PurchaseOrder::money($changes['settled_cents']).'.',
            'reject' => 'Recorded as turned down.',
            'withdraw' => 'Withdrawn.',
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(InsurancePolicy::KINDS))],
            'insurer' => ['required', 'string', 'max:120'],
            'broker' => ['nullable', 'string', 'max:120'],
            'policy_number' => ['required', 'string', 'max:60'],
            'cover' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'premium' => ['required', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'excess' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'sum_insured' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'ends_on.after' => 'It has to end after it starts.',
            'premium.regex' => 'Give the premium in pounds, e.g. 4,250.',
            'excess.regex' => 'Give the excess in pounds, e.g. 250.',
            'sum_insured.regex' => 'Give the sum insured in pounds, e.g. 2,500,000.',
        ]);
        $cents = fn (?string $amount): ?int => filled($amount) ? PurchaseOrder::parseCents($amount) : null;

        return [
            'kind' => $data['kind'],
            'insurer' => trim($data['insurer']),
            'broker' => filled($data['broker'] ?? null) ? trim($data['broker']) : null,
            'policy_number' => trim($data['policy_number']),
            'cover' => filled($data['cover'] ?? null) ? trim($data['cover']) : null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'premium_cents' => PurchaseOrder::parseCents($data['premium']),
            'excess_cents' => $cents($data['excess'] ?? null),
            'sum_insured_cents' => $cents($data['sum_insured'] ?? null),
            'owner_id' => $data['owner_id'] ?? null,
        ];
    }
}
