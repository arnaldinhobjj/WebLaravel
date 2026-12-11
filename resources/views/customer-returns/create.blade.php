@extends('layouts.app')

@section('title', 'Record a customer return')

@section('content')
    <a href="{{ route('customer-returns.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Customer returns</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Record a customer return</h2>
        </div>
    </div>

    <form method="POST" action="{{ route('customer-returns.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <h3 class="sub-title">Customer</h3>
            <label class="field">
                <span>Customer</span>
                <input type="text" name="customer" maxlength="120" required value="{{ old('customer') }}" @error('customer') aria-invalid="true" @enderror>
                @error('customer') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Their order number <small class="muted">(optional)</small></span>
                    <input type="text" name="order_reference" maxlength="60" value="{{ old('order_reference') }}">
                </label>
                <label class="field">
                    <span>Contact <small class="muted">(optional)</small></span>
                    <input type="text" name="contact" maxlength="150" value="{{ old('contact') }}" placeholder="Email or phone">
                </label>
            </div>
        </div>

        <div class="card">
            <h3 class="sub-title">What’s coming back</h3>
            <label class="field">
                <span>Stock item <small class="muted">(if it’s one we keep)</small></span>
                <select name="stock_item_id" @error('stock_item_id') aria-invalid="true" @enderror>
                    <option value="">—</option>
                    @foreach ($stockItems as $stockItem)
                        <option value="{{ $stockItem->id }}" @selected((string) old('stock_item_id') === (string) $stockItem->id)>{{ $stockItem->name }} ({{ $stockItem->sku }})</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span>Or describe it</span>
                <input type="text" name="item" maxlength="200" value="{{ old('item') }}" @error('item') aria-invalid="true" @enderror>
                @error('item') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>How many</span>
                    <input type="number" name="quantity" min="1" max="10000" required value="{{ old('quantity', 1) }}" @error('quantity') aria-invalid="true" @enderror>
                    @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Why</span>
                    <select name="reason" required>
                        @foreach (\App\Models\CustomerReturn::REASONS as $key => $label)
                            <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Details <small class="muted">(optional)</small></span>
                <textarea name="details" rows="3" maxlength="1000">{{ old('details') }}</textarea>
            </label>
            <label class="check"><input type="checkbox" name="already_here" value="1" @checked(old('already_here'))> It has already arrived</label>
            <button type="submit" class="btn btn-primary">Record</button>
        </div>
    </form>
@endsection
