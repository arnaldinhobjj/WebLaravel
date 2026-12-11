@extends('layouts.app')

@section('title', $subscription->exists ? 'Edit '.$subscription->name : 'Add a subscription')

@section('content')
    <a href="{{ route('subscriptions.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Software subscriptions</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $subscription->exists ? 'Edit '.$subscription->name : 'Add a subscription' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $subscription->exists ? route('subscriptions.update', $subscription) : route('subscriptions.store') }}" class="narrow-form">
        @csrf
        @if ($subscription->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Software</span>
                    <input type="text" name="name" required maxlength="120" value="{{ old('name', $subscription->name) }}" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>From <small class="muted">(optional)</small></span>
                    <input type="text" name="vendor" maxlength="120" value="{{ old('vendor', $subscription->vendor) }}" @error('vendor') aria-invalid="true" @enderror>
                    @error('vendor') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Kind</span>
                    <select name="category" required>
                        @foreach (\App\Models\SoftwareSubscription::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $subscription->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Supplier record <small class="muted">(optional)</small></span>
                    <select name="supplier_id">
                        <option value="">—</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $subscription->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Price, £</span>
                    <input type="text" name="cost" required inputmode="decimal" value="{{ old('cost', $subscription->cost_cents !== null ? number_format($subscription->cost_cents / 100, 2, '.', '') : null) }}" @error('cost') aria-invalid="true" @enderror>
                    @error('cost') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Paid</span>
                    <select name="billing" required>
                        @foreach (\App\Models\SoftwareSubscription::BILLING as $key => $label)
                            <option value="{{ $key }}" @selected(old('billing', $subscription->billing) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('billing') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Licences paid for <small class="muted">(optional)</small></span>
                    <input type="number" name="seats_total" min="1" max="100000" value="{{ old('seats_total', $subscription->seats_total) }}" @error('seats_total') aria-invalid="true" @enderror>
                    @error('seats_total') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Licences in use <small class="muted">(optional)</small></span>
                    <input type="number" name="seats_used" min="0" max="100000" value="{{ old('seats_used', $subscription->seats_used) }}" @error('seats_used') aria-invalid="true" @enderror>
                    @error('seats_used') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Next renewal</span>
                    <input type="date" name="renews_on" required value="{{ old('renews_on', $subscription->renews_on?->toDateString()) }}" @error('renews_on') aria-invalid="true" @enderror>
                    @error('renews_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Days’ notice to cancel</span>
                    <input type="number" name="notice_days" required min="0" max="365" value="{{ old('notice_days', $subscription->notice_days) }}" @error('notice_days') aria-invalid="true" @enderror>
                    @error('notice_days') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="check"><input type="hidden" name="auto_renews" value="0"><input type="checkbox" name="auto_renews" value="1" @checked(old('auto_renews', $subscription->auto_renews))> Renews by itself unless we cancel</label>
            <label class="field">
                <span>Looked after by <small class="muted">(optional)</small></span>
                <select name="owner_id">
                    <option value="">—</option>
                    @foreach ($people as $person)
                        <option value="{{ $person->id }}" @selected((string) old('owner_id', $subscription->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
                @error('owner_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Notes <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="1000">{{ old('notes', $subscription->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">{{ $subscription->exists ? 'Save' : 'Add subscription' }}</button>
        </div>
    </form>

    @if ($subscription->exists)
        @can('subscriptions.delete')
            <form method="POST" action="{{ route('subscriptions.destroy', $subscription) }}" class="narrow-form" data-confirm="Remove {{ $subscription->name }}? Cancel it instead to keep the record.">
                @csrf @method('DELETE')
                <button type="submit" class="link-btn danger">Remove this subscription</button>
            </form>
        @endcan
    @endif
@endsection
