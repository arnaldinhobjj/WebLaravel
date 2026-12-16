@extends('layouts.app')

@section('title', $contract->exists ? 'Edit '.$contract->title : 'New contract')

@section('content')
    <a href="{{ $contract->exists ? route('contracts.show', $contract) : route('contracts.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $contract->exists ? $contract->title : 'Contracts' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $contract->exists ? 'Edit contract' : 'New contract' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $contract->exists ? route('contracts.update', $contract) : route('contracts.store') }}" class="narrow-form">
        @csrf
        @if ($contract->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Title</span>
                    <input type="text" name="title" maxlength="120" required value="{{ old('title', $contract->title) }}" placeholder="e.g. Lift maintenance" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Supplier</span>
                    <select name="supplier_id" required>
                        <option value="">Choose…</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $contract->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Starts</span>
                    <input type="date" name="starts_on" required value="{{ old('starts_on', $contract->starts_on?->toDateString()) }}" @error('starts_on') aria-invalid="true" @enderror>
                    @error('starts_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Ends <small>(empty = open-ended)</small></span>
                    <input type="date" name="ends_on" value="{{ old('ends_on', $contract->ends_on?->toDateString()) }}" @error('ends_on') aria-invalid="true" @enderror>
                    @error('ends_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Notice <small>(days)</small></span>
                    <input type="number" name="notice_days" min="0" max="730" required value="{{ old('notice_days', $contract->notice_days) }}" @error('notice_days') aria-invalid="true" @enderror>
                    @error('notice_days') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <div class="field">
                    <span>Renewal</span>
                    <input type="hidden" name="auto_renews" value="0">
                    <label class="check"><input type="checkbox" name="auto_renews" value="1" @checked(old('auto_renews', $contract->auto_renews))> <span>Renews by itself unless notice is given</span></label>
                </div>
                <label class="field">
                    <span>Renews for <small>(months)</small></span>
                    <input type="number" name="renewal_months" min="1" max="120" required value="{{ old('renewal_months', $contract->renewal_months) }}" @error('renewal_months') aria-invalid="true" @enderror>
                    @error('renewal_months') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Value a year <small>(optional)</small></span>
                    <input type="text" inputmode="decimal" name="annual_value" maxlength="20" placeholder="0.00" value="{{ old('annual_value', $contract->annual_value_cents === null ? '' : number_format($contract->annual_value_cents / 100, 2, '.', '')) }}" @error('annual_value') aria-invalid="true" @enderror>
                    @error('annual_value') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Reference <small>(optional)</small></span>
                    <input type="text" name="reference" maxlength="60" value="{{ old('reference', $contract->reference) }}" placeholder="Their contract number">
                    @error('reference') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Owner <small>(who decides on renewal)</small></span>
                    <select name="owner_id">
                        <option value="">Nobody</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $contract->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('owner_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="4" maxlength="5000" placeholder="What it covers, price changes, how to give notice…">{{ old('notes', $contract->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <x-custom-fields area="contracts" :record="$contract" />
        <div class="form-actions">
            <a href="{{ $contract->exists ? route('contracts.show', $contract) : route('contracts.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $contract->exists ? 'Save' : 'Add contract' }}</button>
        </div>
    </form>
@endsection
