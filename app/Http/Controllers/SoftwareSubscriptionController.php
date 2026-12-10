<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\SoftwareSubscription;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Software subscriptions: what each costs a year, how many licences are
 * used, and when to give notice before it renews.
 */
class SoftwareSubscriptionController extends Controller
{
    public const TABS = ['active' => 'Active', 'cancelled' => 'Cancelled'];

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'active';
        $active = SoftwareSubscription::active()->get();

        return view('subscriptions.index', [
            'tab' => $tab,
            'subscriptions' => SoftwareSubscription::with(['owner', 'supplier'])->where('status', $tab)
                ->orderBy($tab === 'active' ? 'renews_on' : 'name')->get(),
            'annualCents' => $active->sum(fn (SoftwareSubscription $subscription): int => $subscription->annualCents()),
            'monthlyCents' => $active->sum(fn (SoftwareSubscription $subscription): int => $subscription->monthlyCents()),
            'renewingSoon' => $active->filter->renewsSoon()->count(),
            'unusedSeats' => (int) $active->sum(fn (SoftwareSubscription $subscription): int => $subscription->unusedSeats() ?? 0),
        ]);
    }

    public function create(): View
    {
        return view('subscriptions.form', [
            'subscription' => new SoftwareSubscription(['billing' => 'annual', 'auto_renews' => true, 'notice_days' => 30, 'category' => 'productivity']),
            ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $subscription = SoftwareSubscription::create([...$this->validated($request), 'status' => 'active']);

        return redirect()->route('subscriptions.index')->with('status', "Added {$subscription->name}. It renews on {$subscription->renews_on->format('j M Y')}.");
    }

    public function edit(SoftwareSubscription $subscription): View
    {
        return view('subscriptions.form', ['subscription' => $subscription, ...$this->choices()]);
    }

    public function update(Request $request, SoftwareSubscription $subscription): RedirectResponse
    {
        $subscription->update($this->validated($request, $subscription));

        return redirect()->route('subscriptions.index', ['tab' => $subscription->status])->with('status', "Saved {$subscription->name}.");
    }

    /**
     * Records that it renewed: the renewal date moves on a billing period,
     * and the price can change.
     */
    public function renew(Request $request, SoftwareSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->isActive(), 409, 'This subscription has been cancelled.');
        $data = $request->validateWithBag('renew'.$subscription->id, [
            'renews_on' => ['required', 'date_equals:'.$subscription->renews_on->toDateString()],
            'cost' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'renews_on.date_equals' => 'Someone has already recorded this renewal; reload the page.',
            'cost.regex' => 'Give the new price in pounds, e.g. 1,200.',
        ]);

        $next = $subscription->nextRenewal();
        $changes = ['renews_on' => $next->toDateString()];
        if (filled($data['cost'] ?? null)) {
            $changes['cost_cents'] = PurchaseOrder::parseCents($data['cost']);
        }
        $updated = SoftwareSubscription::whereKey($subscription->id)->where('status', 'active')->whereDate('renews_on', $data['renews_on'])->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'Someone has already recorded this renewal; reload the page.');
        $subscription->refresh();

        return back()->with('status', "{$subscription->name} renewed. Next renewal {$subscription->renews_on->format('j M Y')} at ".PurchaseOrder::money($subscription->cost_cents).'.');
    }

    public function cancel(Request $request, SoftwareSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->isActive(), 409, 'This subscription has already been cancelled.');
        $data = $request->validateWithBag('cancel'.$subscription->id, [
            'cancelled_on' => ['required', 'date', 'before_or_equal:'.today()->addYear()->toDateString()],
        ]);
        $subscription->update(['status' => 'cancelled', 'cancelled_on' => $data['cancelled_on'], 'auto_renews' => false]);

        return redirect()->route('subscriptions.index')->with('status', "Cancelled {$subscription->name}. It ends on {$subscription->cancelled_on->format('j M Y')}.");
    }

    public function destroy(SoftwareSubscription $subscription): RedirectResponse
    {
        $subscription->delete();

        return redirect()->route('subscriptions.index', ['tab' => $subscription->status])->with('status', "Removed {$subscription->name}.");
    }

    /**
     * @return array{people: Collection<int, User>, suppliers: Collection<int, Supplier>}
     */
    private function choices(): array
    {
        return ['people' => User::orderBy('name')->get(['id', 'name']), 'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SoftwareSubscription $subscription = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'category' => ['required', Rule::in(array_keys(SoftwareSubscription::CATEGORIES))],
            'billing' => ['required', Rule::in(array_keys(SoftwareSubscription::BILLING))],
            'cost' => ['required', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'seats_total' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'seats_used' => array_values(array_filter(['nullable', 'integer', 'min:0', 'max:100000', $request->filled('seats_total') ? 'lte:seats_total' : null])),
            'renews_on' => array_values(array_filter(['required', 'date', $subscription === null ? 'after_or_equal:today' : null])),
            'auto_renews' => ['nullable', 'boolean'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'cost.regex' => 'Give the price in pounds, e.g. 49 or 1,200.00.',
            'seats_used.lte' => 'More licences are used than are paid for.',
            'renews_on.after_or_equal' => 'Give the next renewal date.',
        ]);

        return [
            'name' => trim($data['name']),
            'vendor' => filled($data['vendor'] ?? null) ? trim($data['vendor']) : null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'owner_id' => $data['owner_id'] ?? null,
            'category' => $data['category'],
            'billing' => $data['billing'],
            'cost_cents' => PurchaseOrder::parseCents($data['cost']),
            'seats_total' => $data['seats_total'] ?? null,
            'seats_used' => $data['seats_used'] ?? null,
            'renews_on' => $data['renews_on'],
            'auto_renews' => (bool) ($data['auto_renews'] ?? false),
            'notice_days' => (int) $data['notice_days'],
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }
}
