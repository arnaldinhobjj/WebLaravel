@extends('layouts.app')

@section('title', $booking->number())

@section('content')
    <a href="{{ route('couriers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Couriers</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $booking->number() }} · {{ $booking->recipient }}</h2>
            <p class="page-sub">
                {{ \App\Models\CourierBooking::SERVICES[$booking->service] }} ·
                <span @class(['pill', 'status-waiting' => $booking->status === 'requested', 'pill-pass' => $booking->status === 'delivered', 'pill-fail' => $booking->status === 'failed', 'status-closed' => $booking->status === 'cancelled'])>{{ \App\Models\CourierBooking::STATUSES[$booking->status] }}</span>
                @if ($booking->missedCollection()) <span class="due-badge is-overdue">not collected</span> @elseif ($booking->needsChasing()) <span class="due-badge is-overdue">over {{ \App\Models\CourierBooking::CHASE_DAYS }} days</span> @endif
            </p>
        </div>
    </div>

    @php($books = auth()->user()->can('couriers.edit'))
    <div @class(['ticket-layout' => $books && $booking->isOpen()])>
        <div>
            <dl class="facts card">
                <dt>To</dt><dd>{{ $booking->recipient }}<br>{!! nl2br(e($booking->address)) !!}<br>{{ $booking->postcode }}@if ($booking->phone) · {{ $booking->phone }}@endif</dd>
                <dt>What</dt><dd>{{ $booking->contents }} · {{ $booking->parcels }} {{ str('parcel')->plural($booking->parcels) }}@if ($booking->weight_kg !== null) · {{ rtrim(rtrim((string) $booking->weight_kg, '0'), '.') }} kg @endif</dd>
                <dt>Asked for</dt><dd>{{ $booking->created_at->format('j M Y') }}@if ($booking->requestedBy) by {{ $booking->requestedBy->name }}@endif @if ($booking->needed_by) · needed by {{ $booking->needed_by->format('D j M') }}@endif</dd>
                @if ($booking->carrier)
                    <dt>Carrier</dt>
                    <dd>
                        {{ $booking->carrierLabel() }}, collecting {{ $booking->collection_on?->format('D j M') }}
                        @if ($booking->tracking_number) · @if ($booking->trackingUrl())<a href="{{ $booking->trackingUrl() }}" target="_blank" rel="noopener noreferrer">{{ $booking->tracking_number }}</a>@else{{ $booking->tracking_number }}@endif @endif
                        @if ($booking->bookedBy) <div class="muted small">Booked by {{ $booking->bookedBy->name }}</div> @endif
                    </dd>
                @endif
                @if ($books && $booking->cost_cents !== null) <dt>Cost</dt><dd>{{ \App\Models\PurchaseOrder::money($booking->cost_cents) }}</dd> @endif
                @if ($booking->delivered_on) <dt>Delivered</dt><dd>{{ $booking->delivered_on->format('D j M Y') }}</dd> @endif
                @if ($booking->status_note) <dt>{{ $booking->status === 'failed' ? 'What went wrong' : 'Note' }}</dt><dd>{{ $booking->status_note }}</dd> @endif
            </dl>

            @if (! $books && $booking->status === 'requested' && $booking->requested_by_id === auth()->id())
                <form method="POST" action="{{ route('couriers.cancel', $booking) }}" data-confirm="Cancel {{ $booking->number() }}?">
                    @csrf
                    <button type="submit" class="link-btn danger">Cancel this request</button>
                </form>
            @endif
        </div>

        @if ($books && $booking->isOpen())
            <aside class="ticket-sidebar">
                @if (in_array($booking->status, ['requested', 'booked'], true))
                    <form method="POST" action="{{ route('couriers.book', $booking) }}" class="card">
                        @csrf
                        <h3 class="sub-title">{{ $booking->status === 'requested' ? 'Book it' : 'Change the booking' }}</h3>
                        <label class="field">
                            <span>Carrier</span>
                            <select name="carrier" required @error('carrier', 'book') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach (\App\Models\CourierBooking::CARRIERS as $key => $carrier)
                                    <option value="{{ $key }}" @selected(old('carrier', $booking->carrier) === $key)>{{ $carrier['label'] }}</option>
                                @endforeach
                            </select>
                            @error('carrier', 'book') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Service</span>
                            <select name="service" required>
                                @foreach (\App\Models\CourierBooking::SERVICES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('service', $booking->service) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Collection</span>
                            <input type="date" name="collection_on" required value="{{ old('collection_on', $booking->collection_on?->toDateString() ?? today()->toDateString()) }}" @error('collection_on', 'book') aria-invalid="true" @enderror>
                            @error('collection_on', 'book') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Tracking number <small class="muted">(optional)</small></span>
                            <input type="text" name="tracking_number" maxlength="60" value="{{ old('tracking_number', $booking->tracking_number) }}">
                        </label>
                        <label class="field">
                            <span>Cost, £ <small class="muted">(optional)</small></span>
                            <input type="text" name="cost" inputmode="decimal" value="{{ old('cost', $booking->cost_cents !== null ? number_format($booking->cost_cents / 100, 2, '.', '') : '') }}" @error('cost', 'book') aria-invalid="true" @enderror>
                            @error('cost', 'book') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">{{ $booking->status === 'requested' ? 'Book' : 'Save' }}</button>
                    </form>
                @endif

                @if (in_array($booking->status, ['booked', 'collected'], true))
                    <div class="card">
                        <h3 class="sub-title">Progress</h3>
                        @if ($booking->status === 'booked')
                            <form method="POST" action="{{ route('couriers.progress', $booking) }}">
                                @csrf
                                <input type="hidden" name="to" value="collected">
                                <button type="submit" class="btn">Collected</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('couriers.progress', $booking) }}">
                            @csrf
                            <input type="hidden" name="to" value="delivered">
                            <label class="field">
                                <span>Delivered on</span>
                                <input type="date" name="delivered_on" required max="{{ today()->toDateString() }}" value="{{ old('delivered_on', today()->toDateString()) }}" @error('delivered_on', 'progress') aria-invalid="true" @enderror>
                                @error('delivered_on', 'progress') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-primary">Delivered</button>
                        </form>
                        <form method="POST" action="{{ route('couriers.progress', $booking) }}">
                            @csrf
                            <input type="hidden" name="to" value="failed">
                            <label class="field">
                                <span>Not delivered: what happened?</span>
                                <input type="text" name="status_note" maxlength="300" required value="{{ old('status_note') }}" @error('status_note', 'progress') aria-invalid="true" @enderror>
                                @error('status_note', 'progress') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn">Not delivered</button>
                        </form>
                    </div>
                @endif

                @if (in_array($booking->status, ['requested', 'booked'], true))
                    <form method="POST" action="{{ route('couriers.cancel', $booking) }}" class="card" data-confirm="Cancel {{ $booking->number() }}?">
                        @csrf
                        <label class="field">
                            <span>Cancel, because <small class="muted">(optional)</small></span>
                            <input type="text" name="status_note" maxlength="300">
                        </label>
                        <button type="submit" class="link-btn danger">Cancel booking</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
