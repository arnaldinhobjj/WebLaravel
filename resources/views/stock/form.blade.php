@extends('layouts.app')

@section('title', $item->exists ? 'Edit '.$item->name : 'New stock item')

@section('content')
    <a href="{{ $item->exists ? route('stock.show', $item) : route('stock.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $item->exists ? $item->name : 'Stock' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $item->exists ? 'Edit stock item' : 'New stock item' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $item->exists ? route('stock.update', $item) : route('stock.store') }}" class="narrow-form">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $item->name) }}" placeholder="e.g. M12 anchor bolt" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>SKU</span>
                    <input type="text" name="sku" maxlength="40" required value="{{ old('sku', $item->sku) }}" placeholder="e.g. BOLT-M12" @error('sku') aria-invalid="true" @enderror>
                    @error('sku') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Unit</span>
                    <input type="text" name="unit" maxlength="20" required value="{{ old('unit', $item->unit) }}" placeholder="each, box, litre" @error('unit') aria-invalid="true" @enderror>
                    @error('unit') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Minimum level <small>(0 = no minimum)</small></span>
                    <input type="number" name="min_level" min="0" max="1000000" required value="{{ old('min_level', $item->min_level) }}" @error('min_level') aria-invalid="true" @enderror>
                    @error('min_level') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Reorder quantity</span>
                    <input type="number" name="reorder_quantity" min="0" max="1000000" required value="{{ old('reorder_quantity', $item->reorder_quantity) }}" @error('reorder_quantity') aria-invalid="true" @enderror>
                    @error('reorder_quantity') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Price each <small>(optional)</small></span>
                    <input type="text" inputmode="decimal" name="unit_price" maxlength="20" placeholder="0.00" value="{{ old('unit_price', $item->unit_price_cents === null ? '' : number_format($item->unit_price_cents / 100, 2, '.', '')) }}" @error('unit_price') aria-invalid="true" @enderror>
                    @error('unit_price') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Usual supplier <small>(optional, used when reordering)</small></span>
                <select name="supplier_id">
                    <option value="">None</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $item->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="5000" placeholder="Where it sits on the shelf, what it fits…">{{ old('notes', $item->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $item->exists ? route('stock.show', $item) : route('stock.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $item->exists ? 'Save' : 'Add item' }}</button>
        </div>
    </form>
@endsection
