@extends('layouts.app')

@section('title', $shipment->exists ? "Edit shipment #{$shipment->id}" : 'New shipment')

@section('content')
    <a href="{{ route('shipments.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Shipments</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $shipment->exists ? "Edit shipment #{$shipment->id}" : ($shipment->isInbound() ? 'Expected delivery' : 'Outbound shipment') }}</h2>
            @if ($shipment->exists)
                <p class="page-sub">{{ \App\Models\Shipment::DIRECTIONS[$shipment->direction] }} · @include('shipments._status')</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $shipment->exists ? route('shipments.update', $shipment) : route('shipments.store') }}" class="narrow-form">
        @csrf
        @if ($shipment->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>What is it?</span>
                    <input type="text" name="title" maxlength="160" required value="{{ old('title', $shipment->title) }}" placeholder="e.g. Pump spares, 2 pallets" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Direction</span>
                    <select name="direction">
                        @foreach (\App\Models\Shipment::DIRECTIONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('direction', $shipment->direction) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Supplier <small>(optional)</small></span>
                    <select name="supplier_id">
                        <option value="">None</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $shipment->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Or from / to <small>(optional)</small></span>
                    <input type="text" name="counterparty" maxlength="120" value="{{ old('counterparty', $shipment->counterparty) }}" placeholder="e.g. Customer, repair shop, other site" @error('counterparty') aria-invalid="true" @enderror>
                    @error('counterparty') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            @if ($orders !== null)
                <label class="field">
                    <span>For purchase order <small>(inbound; receiving it marks the order received)</small></span>
                    <select name="purchase_order_id">
                        <option value="">None</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" @selected((string) old('purchase_order_id', $shipment->purchase_order_id) === (string) $order->id)>#{{ $order->id }} {{ $order->title }}</option>
                        @endforeach
                    </select>
                    @error('purchase_order_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endif
            <div class="field-row">
                <label class="field">
                    <span>Carrier <small>(optional)</small></span>
                    <input type="text" name="carrier" maxlength="60" list="carriers" value="{{ old('carrier', $shipment->carrier) }}" @error('carrier') aria-invalid="true" @enderror>
                    <datalist id="carriers">
                        @foreach (['DHL', 'UPS', 'FedEx', 'DPD', 'Royal Mail'] as $carrier)
                            <option value="{{ $carrier }}">
                        @endforeach
                    </datalist>
                    @error('carrier') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Tracking number <small>(optional)</small></span>
                    <input type="text" name="tracking_number" maxlength="80" value="{{ old('tracking_number', $shipment->tracking_number) }}" @error('tracking_number') aria-invalid="true" @enderror>
                    @error('tracking_number') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Packages <small>(optional)</small></span>
                    <input type="number" name="packages" min="1" max="9999" value="{{ old('packages', $shipment->packages) }}" @error('packages') aria-invalid="true" @enderror>
                    @error('packages') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Expected on <small>(optional)</small></span>
                    <input type="date" name="expected_on" value="{{ old('expected_on', $shipment->expected_on?->toDateString()) }}" @error('expected_on') aria-invalid="true" @enderror>
                    @error('expected_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(where it arrives or leaves)</small></span>
                    <select name="building_id">
                        <option value="">Not set</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id', $shipment->building_id) === (string) $building->id)>{{ $building->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="2000" placeholder="Needs a forklift, deliver to gate 2…">{{ old('notes', $shipment->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('shipments.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $shipment->exists ? 'Save' : 'Log shipment' }}</button>
        </div>
    </form>

    @if ($shipment->exists)
        <div class="narrow-form">
            @if ($shipment->isOpen())
                <form method="POST" action="{{ route('shipments.status', $shipment) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="cancelled">
                    <p><button type="submit" class="link-btn" data-confirm-click="Cancel shipment #{{ $shipment->id }}?">Cancel this shipment</button></p>
                </form>
            @endif
            @can('shipments.delete')
                <form method="POST" action="{{ route('shipments.destroy', $shipment) }}" data-confirm="Remove shipment #{{ $shipment->id }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this shipment</button></p>
                </form>
            @endcan
        </div>
    @endif
@endsection
