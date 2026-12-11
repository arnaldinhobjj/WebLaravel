@extends('layouts.app')

@section('title', 'Start a return')

@section('content')
    <a href="{{ route('supplier-returns.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Returns to supplier</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Start a return</h2>
            <p class="page-sub">List what’s going back. Once the supplier gives a return number, record it on the next page.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('supplier-returns.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Supplier</span>
                    <select name="supplier_id" required @error('supplier_id') aria-invalid="true" @enderror>
                        <option value="">—</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $return->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Why</span>
                    <select name="reason" required>
                        @foreach (\App\Models\SupplierReturn::REASONS as $key => $label)
                            <option value="{{ $key }}" @selected(old('reason', $return->reason) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>For a delivery discrepancy <small class="muted">(optional)</small></span>
                <select name="delivery_discrepancy_id">
                    <option value="">None</option>
                    @foreach ($discrepancies as $discrepancy)
                        <option value="{{ $discrepancy->id }}" @selected((string) old('delivery_discrepancy_id', $return->delivery_discrepancy_id) === (string) $discrepancy->id)>{{ $discrepancy->received_on->format('j M') }} · {{ $discrepancy->item }}@if ($discrepancy->supplier) · {{ $discrepancy->supplier->name }}@endif</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="card table-scroll">
            <h3 class="sub-title">Going back</h3>
            @error('lines') <p class="field-error">{{ $message }}</p> @enderror
            <table class="access-table">
                <thead><tr><th>Item</th><th>Stock item <small class="muted">(booked out when sent)</small></th><th>Quantity</th><th>Price each, £</th></tr></thead>
                <tbody>
                    @for ($i = 0; $i < max(5, count($lines)); $i++)
                        <tr>
                            <td><input type="text" name="lines[{{ $i }}][description]" maxlength="150" value="{{ $lines[$i]['description'] ?? '' }}" aria-label="Item {{ $i + 1 }}"></td>
                            <td>
                                <select name="lines[{{ $i }}][stock_item_id]" aria-label="Stock item {{ $i + 1 }}">
                                    <option value="">Not a stock item</option>
                                    @foreach ($stockItems as $stockItem)
                                        <option value="{{ $stockItem->id }}" @selected((string) ($lines[$i]['stock_item_id'] ?? '') === (string) $stockItem->id)>{{ $stockItem->name }} ({{ $stockItem->sku }})</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="number" name="lines[{{ $i }}][quantity]" min="1" max="1000000" value="{{ $lines[$i]['quantity'] ?? '' }}" aria-label="Quantity {{ $i + 1 }}" @error("lines.$i.quantity") aria-invalid="true" @enderror>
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

        <div class="card">
            <label class="field">
                <span>Notes <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
            </label>
            <button type="submit" class="btn btn-primary">Start the return</button>
        </div>
    </form>
@endsection
