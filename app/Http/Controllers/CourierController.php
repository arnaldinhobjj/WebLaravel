<?php

namespace App\Http\Controllers;

use App\Models\CourierBooking;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Courier bookings: anyone asks for a parcel to go out, the mailroom books
 * it with a carrier, and both follow it until it's delivered.
 */
class CourierController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists((string) $request->query('tab'), CourierBooking::TABS) ? (string) $request->query('tab') : 'open';
        $books = $me->hasPermission('couriers.edit');

        return view('couriers.index', [
            'tab' => $tab,
            'books' => $books,
            'bookings' => CourierBooking::with('requestedBy')->visibleTo($me)->inTab($tab)
                ->orderByRaw("case when status = 'requested' then 0 when status = 'booked' then 1 when status = 'collected' then 2 else 3 end")
                ->orderByDesc('id')->paginate(25)->withQueryString(),
            'toBook' => $books ? CourierBooking::where('status', 'requested')->count() : null,
            'collectingToday' => $books ? CourierBooking::where('status', 'booked')->whereDate('collection_on', today())->count() : null,
            'late' => $books ? CourierBooking::whereIn('status', ['booked', 'collected'])->get()->filter(fn (CourierBooking $booking): bool => $booking->missedCollection() || $booking->needsChasing())->count() : null,
            'spentThisMonthCents' => $books ? (int) CourierBooking::whereNotIn('status', ['requested', 'cancelled'])->whereDate('collection_on', '>=', today()->startOfMonth())->sum('cost_cents') : null,
        ]);
    }

    public function create(): View
    {
        return view('couriers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:500'],
            'postcode' => ['required', 'string', 'max:12'],
            'phone' => ['nullable', 'string', 'max:30'],
            'contents' => ['required', 'string', 'max:200'],
            'parcels' => ['required', 'integer', 'min:1', 'max:99'],
            'weight_kg' => ['nullable', 'numeric', 'min:0.01', 'max:1000', 'decimal:0,2'],
            'service' => ['required', Rule::in(array_keys(CourierBooking::SERVICES))],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
        ], [
            'needed_by.after_or_equal' => 'That day has gone.',
            'weight_kg.decimal' => 'Give the weight in kilos, e.g. 2.5.',
        ]);

        $me = CurrentUser::get();
        $booking = CourierBooking::create([
            ...collect($data)->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)->all(),
            'postcode' => mb_strtoupper(trim($data['postcode'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'status' => 'requested',
            'requested_by_id' => $me->id,
        ]);

        Notification::send(
            User::whoCan('couriers.edit')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder("Courier to book: {$booking->recipient}", "{$me->name} asked for {$booking->parcels} ".str('parcel')->plural($booking->parcels).' to go '.mb_strtolower(CourierBooking::SERVICES[$booking->service]).($booking->needed_by ? ', needed by '.$booking->needed_by->format('D j M') : '').'.', route('couriers.show', $booking, false)),
        );

        return redirect()->route('couriers.show', $booking)->with('status', "Asked for a courier ({$booking->number()}). The mailroom will book it.");
    }

    public function show(CourierBooking $booking): View
    {
        abort_unless($booking->isVisibleTo(CurrentUser::get()), 404);

        return view('couriers.show', ['booking' => $booking->load(['requestedBy', 'bookedBy'])]);
    }

    /**
     * Books it with a carrier, or changes the booking before it's collected.
     */
    public function book(Request $request, CourierBooking $booking): RedirectResponse
    {
        $data = $request->validateWithBag('book', [
            'carrier' => ['required', Rule::in(array_keys(CourierBooking::CARRIERS))],
            'service' => ['required', Rule::in(array_keys(CourierBooking::SERVICES))],
            'tracking_number' => ['nullable', 'string', 'max:60'],
            'cost' => ['nullable', 'regex:/^\d{1,5}(\.\d{1,2})?$/'],
            'collection_on' => ['required', 'date', 'after_or_equal:'.$booking->created_at->toDateString(), 'before_or_equal:'.today()->addDays(60)->toDateString()],
        ], [
            'cost.regex' => 'Give the cost in pounds, e.g. 12 or 12.50.',
            'collection_on.after_or_equal' => 'It can’t be collected before it was asked for.',
        ]);

        $first = $booking->status === 'requested';
        $this->moveOn($booking, ['requested', 'booked'], [
            'status' => 'booked',
            'carrier' => $data['carrier'],
            'service' => $data['service'],
            'tracking_number' => filled($data['tracking_number'] ?? null) ? trim($data['tracking_number']) : null,
            'cost_cents' => filled($data['cost'] ?? null) ? PurchaseOrder::parseCents($data['cost']) : null,
            'collection_on' => $data['collection_on'],
            'booked_by_id' => CurrentUser::get()->id,
        ]);

        $this->tellRequester($booking, ($first ? 'Courier booked' : 'Courier booking changed').": {$booking->recipient}", "{$booking->carrierLabel()}, collecting {$booking->collection_on->format('D j M')}".($booking->tracking_number ? ", tracking {$booking->tracking_number}" : '').'.');

        return redirect()->route('couriers.show', $booking)->with('status', $first ? "Booked with {$booking->carrierLabel()}." : 'Booking changed.');
    }

    /**
     * Collected, delivered or not delivered.
     */
    public function progress(Request $request, CourierBooking $booking): RedirectResponse
    {
        $data = $request->validateWithBag('progress', [
            'to' => ['required', Rule::in(['collected', 'delivered', 'failed'])],
            'delivered_on' => ['exclude_unless:to,delivered', 'required', 'date', 'before_or_equal:today', 'after_or_equal:'.($booking->collection_on ?? $booking->created_at)->toDateString()],
            'status_note' => ['exclude_unless:to,failed', 'required', 'string', 'max:300'],
        ], [
            'delivered_on.after_or_equal' => 'It can’t arrive before it was collected.',
            'delivered_on.before_or_equal' => 'That day hasn’t come yet.',
            'status_note.required' => 'Say what went wrong.',
        ]);

        match ($data['to']) {
            'collected' => $this->moveOn($booking, ['booked'], ['status' => 'collected', 'collection_on' => $booking->collection_on === null || $booking->collection_on->isFuture() ? today() : $booking->collection_on]),
            'delivered' => $this->moveOn($booking, ['booked', 'collected'], ['status' => 'delivered', 'delivered_on' => $data['delivered_on']]),
            'failed' => $this->moveOn($booking, ['booked', 'collected'], ['status' => 'failed', 'status_note' => trim($data['status_note'])]),
        };

        if ($data['to'] === 'delivered') {
            $this->tellRequester($booking, "Delivered: {$booking->recipient}", "Your parcel arrived on {$booking->delivered_on->format('D j M')}.");
        } elseif ($data['to'] === 'failed') {
            $this->tellRequester($booking, "Not delivered: {$booking->recipient}", $booking->status_note);
        }

        return redirect()->route('couriers.show', $booking)->with('status', match ($data['to']) {
            'collected' => 'Marked as collected.',
            'delivered' => 'Marked as delivered.',
            default => 'Marked as not delivered.',
        });
    }

    /**
     * Whoever asked can cancel until it's booked; the mailroom until it's
     * collected.
     */
    public function cancel(Request $request, CourierBooking $booking): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($booking->isVisibleTo($me), 404);
        $books = $me->hasPermission('couriers.edit');
        abort_unless($books || $booking->requested_by_id === $me->id, 403);
        $data = $request->validate(['status_note' => ['nullable', 'string', 'max:300']]);

        $this->moveOn($booking, $books ? ['requested', 'booked'] : ['requested'], ['status' => 'cancelled', 'status_note' => filled($data['status_note'] ?? null) ? trim($data['status_note']) : null]);
        if ($booking->requested_by_id !== $me->id) {
            $this->tellRequester($booking, "Courier cancelled: {$booking->recipient}", "Cancelled by {$me->name}".($booking->status_note ? ": {$booking->status_note}" : '.'));
        }

        return redirect()->route('couriers.show', $booking)->with('status', 'Cancelled.');
    }

    /**
     * Moves the booking on only if it is still as this request found it:
     * the same status, and the same carrier, tracking and collection day,
     * so a rebooking made at the same moment isn't overwritten or marked
     * collected or delivered by mistake.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function moveOn(CourierBooking $booking, array $from, array $changes): void
    {
        abort_unless(in_array($booking->status, $from, true), 409, 'This booking has moved on; reload the page.');
        DB::connection($booking->getConnectionName())->transaction(function () use ($booking, $changes): void {
            $current = CourierBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            foreach (['status', 'carrier', 'service', 'tracking_number', 'collection_on'] as $key) {
                abort_unless($current->getRawOriginal($key) == $booking->getRawOriginal($key), 409, 'This booking has moved on; reload the page.');
            }
            CourierBooking::whereKey($booking->id)->update([...$changes, 'updated_at' => now()]);
        });
        $booking->forceFill($changes)->syncOriginal();
    }

    private function tellRequester(CourierBooking $booking, string $title, string $detail): void
    {
        if ($booking->requestedBy !== null && $booking->requested_by_id !== CurrentUser::get()->id) {
            $booking->requestedBy->notify(new DueDateReminder($title, $detail, route('couriers.show', $booking, false)));
        }
    }
}
