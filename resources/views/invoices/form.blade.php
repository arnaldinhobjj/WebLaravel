@extends('layouts.app')

@section('title', $invoice->exists ? "Edit invoice {$invoice->number}" : 'Log an invoice')

@section('content')
    <a href="{{ $invoice->exists ? route('invoices.show', $invoice) : route('invoices.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $invoice->exists ? "Invoice {$invoice->number}" : 'Invoices' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $invoice->exists ? 'Edit invoice' : 'Log an invoice' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $invoice->exists ? route('invoices.update', $invoice) : route('invoices.store') }}" class="narrow-form">
        @csrf
        @if ($invoice->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Supplier</span>
                    <select name="supplier_id" required @error('supplier_id') aria-invalid="true" @enderror>
                        <option value="">Choose…</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $invoice->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Invoice number</span>
                    <input type="text" name="number" maxlength="60" required value="{{ old('number', $invoice->number) }}" @error('number') aria-invalid="true" @enderror>
                    @error('number') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            @if ($orders !== null)
                <label class="field">
                    <span>For purchase order <small>(checked against its total)</small></span>
                    <select name="purchase_order_id" @error('purchase_order_id') aria-invalid="true" @enderror>
                        <option value="">None</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" @selected((string) old('purchase_order_id', $invoice->purchase_order_id) === (string) $order->id)>#{{ $order->id }} {{ $order->title }} · {{ $order->supplier?->name }} · {{ \App\Models\PurchaseOrder::money($order->total_cents) }}</option>
                        @endforeach
                    </select>
                    @error('purchase_order_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endif
            <div class="field-row">
                <label class="field">
                    <span>Amount ({{ config('fortvale.currency') }})</span>
                    <input type="text" inputmode="decimal" name="amount" maxlength="20" required value="{{ old('amount', $invoice->amount_cents !== null ? number_format($invoice->amount_cents / 100, 2, '.', '') : '') }}" placeholder="0.00" @error('amount') aria-invalid="true" @enderror>
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Issued on</span>
                    <input type="date" name="issued_on" required value="{{ old('issued_on', $invoice->issued_on?->toDateString()) }}" @error('issued_on') aria-invalid="true" @enderror>
                    @error('issued_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Due on</span>
                    <input type="date" name="due_on" required value="{{ old('due_on', $invoice->due_on?->toDateString()) }}" @error('due_on') aria-invalid="true" @enderror>
                    @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $invoice->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $invoice->exists ? route('invoices.show', $invoice) : route('invoices.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $invoice->exists ? 'Save' : 'Log invoice' }}</button>
        </div>
    </form>
@endsection
