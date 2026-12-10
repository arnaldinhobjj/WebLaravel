@extends('layouts.app')

@section('title', $return->number())

@section('content')
    <a href="{{ route('customer-returns.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Customer returns</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $return->number() }} · {{ $return->customer }}</h2>
            <p class="page-sub">
                {{ \App\Models\CustomerReturn::REASONS[$return->reason] }} ·
                <span @class(['pill', 'status-waiting' => $return->status === 'received', 'pill-pass' => $return->status === 'closed', 'status-closed' => $return->status === 'cancelled'])>{{ \App\Models\CustomerReturn::STATUSES[$return->status] }}</span>
                @if ($return->isLate()) <span class="due-badge is-overdue">late</span> @endif
            </p>
        </div>
    </div>

    @php($edits = auth()->user()->can('customer_returns.edit'))
    <div @class(['ticket-layout' => $edits && $return->isOpen()])>
        <div>
            <dl class="facts card">
                <dt>What</dt><dd>{{ $return->quantity }} × {{ $return->item }}@if ($return->stockItem) @can('stock.view') · <a href="{{ route('stock.show', $return->stockItem) }}">stock item</a>@endcan @endif</dd>
                @if ($return->order_reference) <dt>Order</dt><dd>{{ $return->order_reference }}</dd> @endif
                @if ($return->contact) <dt>Contact</dt><dd>{{ $return->contact }}</dd> @endif
                <dt>Recorded</dt><dd>{{ $return->created_at->format('j M Y') }}@if ($return->createdBy) by {{ $return->createdBy->name }}@endif</dd>
                @if ($return->received_on) <dt>Received</dt><dd>{{ $return->received_on->format('j M Y') }}</dd> @endif
                @if ($return->details) <dt>Details</dt><dd>{!! nl2br(e($return->details)) !!}</dd> @endif
                @if ($return->condition) <dt>Condition</dt><dd>{{ \App\Models\CustomerReturn::CONDITIONS[$return->condition] }}@if ($return->restockedWarehouse) · back in stock at {{ $return->restockedWarehouse->name }}@endif</dd> @endif
                @if ($return->outcome) <dt>Settled</dt><dd>{{ \App\Models\CustomerReturn::OUTCOMES[$return->outcome] }}@if ($return->refund_cents !== null) · {{ \App\Models\PurchaseOrder::money($return->refund_cents) }}@endif, {{ $return->closed_on?->format('j M Y') }}@if ($return->inspectedBy) by {{ $return->inspectedBy->name }}@endif</dd> @endif
                @if ($return->closing_note) <dt>Note</dt><dd>{{ $return->closing_note }}</dd> @endif
            </dl>
        </div>

        @if ($edits && $return->isOpen())
            <aside class="ticket-sidebar">
                @if ($return->status === 'expected')
                    <form method="POST" action="{{ route('customer-returns.receive', $return) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Arrived</h3>
                        <label class="field">
                            <span>Received on</span>
                            <input type="date" name="received_on" required max="{{ today()->toDateString() }}" value="{{ old('received_on', today()->toDateString()) }}" @error('received_on', 'receive') aria-invalid="true" @enderror>
                            @error('received_on', 'receive') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Mark received</button>
                    </form>
                    <form method="POST" action="{{ route('customer-returns.cancel', $return) }}" class="card" data-confirm="Close {{ $return->number() }} as never arrived?">
                        @csrf
                        <button type="submit" class="link-btn danger">It never arrived</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('customer-returns.settle', $return) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Inspect and settle</h3>
                        <fieldset class="field">
                            <legend>Condition</legend>
                            @foreach (\App\Models\CustomerReturn::CONDITIONS as $key => $label)
                                <label class="check"><input type="radio" name="condition" value="{{ $key }}" required @checked(old('condition') === $key)> {{ $label }}</label>
                            @endforeach
                            @error('condition', 'settle') <p class="field-error">{{ $message }}</p> @enderror
                        </fieldset>
                        @if ($return->stockItem)
                            <label class="field">
                                <span>Back into stock at <small class="muted">(if it can be sold again and we keep it)</small></span>
                                <select name="warehouse_id" @error('warehouse_id', 'settle') aria-invalid="true" @enderror>
                                    <option value="">—</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                                    @endforeach
                                </select>
                                @error('warehouse_id', 'settle') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        @endif
                        <label class="field">
                            <span>Settled with</span>
                            <select name="outcome" required @error('outcome', 'settle') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach (\App\Models\CustomerReturn::OUTCOMES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('outcome') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('outcome', 'settle') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Refund, £ <small class="muted">(if refunded)</small></span>
                            <input type="text" name="refund" inputmode="decimal" value="{{ old('refund') }}" @error('refund', 'settle') aria-invalid="true" @enderror>
                            @error('refund', 'settle') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small class="muted">(needed if refused)</small></span>
                            <input type="text" name="closing_note" maxlength="500" value="{{ old('closing_note') }}" @error('closing_note', 'settle') aria-invalid="true" @enderror>
                            @error('closing_note', 'settle') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Settle</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
