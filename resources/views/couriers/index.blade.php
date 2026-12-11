@extends('layouts.app')

@section('title', 'Couriers')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Couriers</h2>
            <p class="page-sub">{{ $books ? 'Parcels going out: book each one with a carrier and follow it until it’s delivered.' : 'Need something sent? Ask here and the mailroom will book a courier and let you know the tracking number.' }}</p>
        </div>
        @can('couriers.create')
            <div class="page-head-actions">
                <a href="{{ route('couriers.create') }}" class="btn btn-primary">Ask for a courier</a>
            </div>
        @endcan
    </div>

    @if ($books)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => $toBook > 0])>
                <span class="muted">Waiting to be booked</span>
                <strong>{{ $toBook }}</strong>
            </div>
            <div class="card stat-card">
                <span class="muted">Collecting today</span>
                <strong>{{ $collectingToday }}</strong>
            </div>
            <div @class(['card', 'stat-card', 'is-bad' => $late > 0])>
                <span class="muted">Missed collection or slow</span>
                <strong>{{ $late }}</strong>
            </div>
            <div class="card stat-card">
                <span class="muted">Spent this month</span>
                <strong>{{ \App\Models\PurchaseOrder::money($spentThisMonthCents) }}</strong>
            </div>
        </div>
    @endif

    <nav class="tabs" aria-label="Couriers">
        @foreach (\App\Models\CourierBooking::TABS as $key => $label)
            <a href="{{ route('couriers.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($bookings->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nothing going out.' : 'No courier bookings here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Number</th><th>To</th><th>What</th>@if ($books)<th>Asked by</th>@endif<th>Collection</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($bookings as $booking)
                        <tr>
                            <td class="nowrap"><a href="{{ route('couriers.show', $booking) }}">{{ $booking->number() }}</a></td>
                            <td><strong>{{ $booking->recipient }}</strong> <div class="muted small">{{ $booking->postcode }}</div></td>
                            <td class="wide-cell">{{ $booking->contents }} <div class="muted small">{{ $booking->parcels }} {{ str('parcel')->plural($booking->parcels) }} · {{ \App\Models\CourierBooking::SERVICES[$booking->service] }}@if ($booking->needed_by) · needed by {{ $booking->needed_by->format('j M') }}@endif</div></td>
                            @if ($books)<td class="nowrap">{{ $booking->requestedBy?->name ?? '—' }}</td>@endif
                            <td class="nowrap">
                                @if ($booking->collection_on)
                                    {{ $booking->collection_on->format('D j M') }}
                                    @if ($booking->carrier) <div class="muted small">{{ $booking->carrierLabel() }}@if ($booking->tracking_number) · {{ $booking->tracking_number }}@endif</div> @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <span @class(['pill', 'status-waiting' => $booking->status === 'requested', 'pill-pass' => $booking->status === 'delivered', 'pill-fail' => $booking->status === 'failed', 'status-closed' => $booking->status === 'cancelled'])>{{ \App\Models\CourierBooking::STATUSES[$booking->status] }}</span>
                                @if ($booking->missedCollection())
                                    <div class="due-badge is-overdue">not collected</div>
                                @elseif ($booking->needsChasing())
                                    <div class="due-badge is-overdue">over {{ \App\Models\CourierBooking::CHASE_DAYS }} days</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $bookings->links() }}
    @endif
@endsection
