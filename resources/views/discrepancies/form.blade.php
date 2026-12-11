@extends('layouts.app')

@section('title', $discrepancy->exists ? 'Edit discrepancy' : 'Record a discrepancy')

@section('content')
    <a href="{{ route('discrepancies.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Delivery discrepancies</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $discrepancy->exists ? 'Edit discrepancy' : 'Record a discrepancy' }}</h2>
            @unless ($discrepancy->exists)
                <p class="page-sub">Whoever raised the purchase order hears about it.</p>
            @endunless
        </div>
    </div>

    @php $pounds = fn (?int $cents): ?string => $cents === null ? null : number_format($cents / 100, 2, '.', ''); @endphp
    <form method="POST" action="{{ $discrepancy->exists ? route('discrepancies.update', $discrepancy) : route('discrepancies.store') }}" class="narrow-form">
        @csrf
        @if ($discrepancy->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Purchase order <small class="muted">(if there was one)</small></span>
                    <select name="purchase_order_id">
                        <option value="">None</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" @selected((string) old('purchase_order_id', $discrepancy->purchase_order_id) === (string) $order->id)>{{ $order->title }}@if ($order->supplier) · {{ $order->supplier->name }}@endif</option>
                        @endforeach
                    </select>
                    @error('purchase_order_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Supplier <small class="muted">(taken from the order if picked)</small></span>
                    <select name="supplier_id" @error('supplier_id') aria-invalid="true" @enderror>
                        <option value="">—</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $discrepancy->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Arrived on</span>
                    <input type="date" name="received_on" required max="{{ today()->toDateString() }}" value="{{ old('received_on', $discrepancy->received_on?->toDateString()) }}" @error('received_on') aria-invalid="true" @enderror>
                    @error('received_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>What was wrong</span>
                    <select name="kind" required>
                        @foreach (\App\Models\DeliveryDiscrepancy::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected(old('kind', $discrepancy->kind) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Item</span>
                <input type="text" name="item" maxlength="150" required value="{{ old('item', $discrepancy->item) }}" placeholder="e.g. M10 anchor bolts, box of 50" @error('item') aria-invalid="true" @enderror>
                @error('item') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Quantity expected <small class="muted">(optional)</small></span>
                    <input type="number" name="quantity_expected" min="0" max="1000000" value="{{ old('quantity_expected', $discrepancy->quantity_expected) }}" @error('quantity_expected') aria-invalid="true" @enderror>
                    @error('quantity_expected') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Quantity received <small class="muted">(optional)</small></span>
                    <input type="number" name="quantity_received" min="0" max="1000000" value="{{ old('quantity_received', $discrepancy->quantity_received) }}" @error('quantity_received') aria-invalid="true" @enderror>
                    @error('quantity_received') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Value affected, £ <small class="muted">(optional)</small></span>
                    <input type="text" name="value" inputmode="decimal" value="{{ old('value', $pounds($discrepancy->value_cents)) }}" @error('value') aria-invalid="true" @enderror>
                    @error('value') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Details <small class="muted">(optional)</small></span>
                <textarea name="details" rows="2" maxlength="1000">{{ old('details', $discrepancy->details) }}</textarea>
            </label>
        </div>

        <div class="card">
            <h3 class="sub-title">With the supplier</h3>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Status</span>
                    <select name="status" required>
                        @foreach (\App\Models\DeliveryDiscrepancy::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $discrepancy->status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Raised on <small class="muted">(today if left blank)</small></span>
                    <input type="date" name="raised_on" max="{{ today()->toDateString() }}" value="{{ old('raised_on', $discrepancy->raised_on?->toDateString()) }}" @error('raised_on') aria-invalid="true" @enderror>
                    @error('raised_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Their reference <small class="muted">(optional)</small></span>
                    <input type="text" name="supplier_reference" maxlength="60" value="{{ old('supplier_reference', $discrepancy->supplier_reference) }}">
                </label>
                <label class="field">
                    <span>Put right by <small class="muted">(when resolved)</small></span>
                    <select name="outcome" @error('outcome') aria-invalid="true" @enderror>
                        <option value="">—</option>
                        @foreach (\App\Models\DeliveryDiscrepancy::OUTCOMES as $key => $label)
                            <option value="{{ $key }}" @selected(old('outcome', $discrepancy->outcome) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('outcome') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Credit note, £ <small class="muted">(for a credit)</small></span>
                <input type="text" name="credit" inputmode="decimal" value="{{ old('credit', $pounds($discrepancy->credit_cents)) }}" @error('credit') aria-invalid="true" @enderror>
                @error('credit') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $discrepancy->exists ? 'Save' : 'Record it' }}</button>
        </div>
    </form>
@endsection
