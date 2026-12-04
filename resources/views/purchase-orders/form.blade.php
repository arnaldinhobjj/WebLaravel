@extends('layouts.app')

@section('title', $order->exists ? "Edit purchase order #{$order->id}" : 'New purchase order')

@php
    $lines = old('lines', $order->exists
        ? $order->lines->map(fn ($line) => ['description' => $line->description, 'stock_item_id' => $line->stock_item_id, 'quantity' => $line->quantity, 'unit_price' => number_format($line->unit_price_cents / 100, 2, '.', '')])->all()
        : ($prefillLines ?? []));
    $lines = array_values($lines);
    $rows = min(\App\Models\PurchaseOrder::MAX_LINES, max(5, count($lines) + 2));
@endphp

@section('content')
    <a href="{{ $order->exists ? route('purchase-orders.show', $order) : route('purchase-orders.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $order->exists ? "Purchase order #{$order->id}" : 'Purchase orders' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $order->exists ? "Edit purchase order #{$order->id}" : 'New purchase order' }}</h2>
            <p class="page-sub">It is saved as a draft. Submit it for approval from the next page.</p>
        </div>
    </div>

    <form method="POST" action="{{ $order->exists ? route('purchase-orders.update', $order) : route('purchase-orders.store') }}" class="narrow-form">
        @csrf
        @if ($order->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>What is it for?</span>
                    <input type="text" name="title" maxlength="160" required value="{{ old('title', $order->title) }}" placeholder="e.g. Anchor bolts for aisle 4" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Supplier</span>
                    <select name="supplier_id" required @error('supplier_id') aria-invalid="true" @enderror>
                        <option value="">Choose…</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $order->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}{{ $supplier->canBeOrderedFrom() ? '' : ' ('.mb_strtolower($supplier->statusLabel()).')' }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Needed by <small>(optional)</small></span>
                    <input type="date" name="needed_by" value="{{ old('needed_by', $order->needed_by?->toDateString()) }}" @error('needed_by') aria-invalid="true" @enderror>
                    @error('needed_by') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                @if ($workOrders !== null)
                    <label class="field">
                        <span>For work order <small>(optional)</small></span>
                        <select name="work_order_id">
                            <option value="">None</option>
                            @foreach ($workOrders as $workOrder)
                                <option value="{{ $workOrder->id }}" @selected((string) old('work_order_id', $order->work_order_id) === (string) $workOrder->id)>#{{ $workOrder->id }} {{ $workOrder->title }}</option>
                            @endforeach
                        </select>
                        @error('work_order_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                @endif
            </div>

            <h3 class="sub-title">Lines</h3>
            @error('lines') <p class="field-error">{{ $message }}</p> @enderror
            <div class="table-scroll">
                <table class="access-table po-lines">
                    <thead><tr><th>Item</th>@if ($stockItems !== null)<th class="po-stock">Stock item <small>(optional)</small></th>@endif<th class="po-qty">Quantity</th><th class="po-price">Price each ({{ config('fortvale.currency') }})</th></tr></thead>
                    <tbody>
                        @for ($i = 0; $i < $rows; $i++)
                            <tr>
                                <td>
                                    <input type="text" name="lines[{{ $i }}][description]" maxlength="200" value="{{ $lines[$i]['description'] ?? '' }}" aria-label="Item {{ $i + 1 }}" @if ($i === 0 && ! $order->exists) placeholder="e.g. M12 anchor bolt, box of 50" @endif>
                                    @error("lines.$i.description") <p class="field-error">{{ $message }}</p> @enderror
                                    @if ($stockItems === null && ! empty($lines[$i]['stock_item_id']))
                                        <input type="hidden" name="lines[{{ $i }}][stock_item_id]" value="{{ $lines[$i]['stock_item_id'] }}">
                                    @endif
                                </td>
                                @if ($stockItems !== null)
                                    <td>
                                        <select name="lines[{{ $i }}][stock_item_id]" aria-label="Stock item {{ $i + 1 }}">
                                            <option value="">Not stock</option>
                                            @foreach ($stockItems as $stockItem)
                                                <option value="{{ $stockItem->id }}" @selected((string) ($lines[$i]['stock_item_id'] ?? '') === (string) $stockItem->id)>{{ $stockItem->name }} ({{ $stockItem->sku }})</option>
                                            @endforeach
                                        </select>
                                        @error("lines.$i.stock_item_id") <p class="field-error">{{ $message }}</p> @enderror
                                    </td>
                                @endif
                                <td>
                                    <input type="number" name="lines[{{ $i }}][quantity]" min="1" max="1000000" value="{{ $lines[$i]['quantity'] ?? '' }}" aria-label="Quantity {{ $i + 1 }}">
                                    @error("lines.$i.quantity") <p class="field-error">{{ $message }}</p> @enderror
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="lines[{{ $i }}][unit_price]" maxlength="20" value="{{ $lines[$i]['unit_price'] ?? '' }}" aria-label="Price each {{ $i + 1 }}" placeholder="0.00">
                                    @error("lines.$i.unit_price") <p class="field-error">{{ $message }}</p> @enderror
                                </td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            <p class="muted small">Lines for a stock item go into a warehouse when they arrive. Empty rows are ignored. Save to get more rows (up to {{ \App\Models\PurchaseOrder::MAX_LINES }}).</p>

            <label class="field">
                <span>Notes for the approver <small>(optional)</small></span>
                <textarea name="description" rows="4" maxlength="5000" placeholder="Why it’s needed, quote reference, delivery address…">{{ old('description', $order->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $order->exists ? route('purchase-orders.show', $order) : route('purchase-orders.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $order->exists ? 'Save' : 'Save draft' }}</button>
        </div>
    </form>
@endsection
