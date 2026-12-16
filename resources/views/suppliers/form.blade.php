@extends('layouts.app')

@section('title', $supplier->exists ? 'Edit '.$supplier->name : 'New supplier')

@section('content')
    <a href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $supplier->exists ? $supplier->name : 'Suppliers' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $supplier->exists ? 'Edit supplier' : 'New supplier' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="narrow-form">
        @csrf
        @if ($supplier->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $supplier->name) }}" placeholder="e.g. Nordic Boilers" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Category</span>
                    <select name="category">
                        @foreach (\App\Models\Supplier::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('category', $supplier->category) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Status</span>
                    <select name="status">
                        @foreach (\App\Models\Supplier::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $supplier->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Contact name <small>(optional)</small></span>
                    <input type="text" name="contact_name" maxlength="120" value="{{ old('contact_name', $supplier->contact_name) }}" @error('contact_name') aria-invalid="true" @enderror>
                    @error('contact_name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Account number <small>(optional)</small></span>
                    <input type="text" name="account_number" maxlength="60" value="{{ old('account_number', $supplier->account_number) }}" placeholder="Our account with them" @error('account_number') aria-invalid="true" @enderror>
                    @error('account_number') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Email <small>(optional)</small></span>
                    <input type="email" name="email" maxlength="255" value="{{ old('email', $supplier->email) }}" @error('email') aria-invalid="true" @enderror>
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Phone <small>(optional)</small></span>
                    <input type="tel" name="phone" maxlength="40" value="{{ old('phone', $supplier->phone) }}" @error('phone') aria-invalid="true" @enderror>
                    @error('phone') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="4" maxlength="5000" placeholder="Lead times, minimum order, why it is on hold…">{{ old('notes', $supplier->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <x-custom-fields area="suppliers" :record="$supplier" />
        <div class="form-actions">
            <a href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $supplier->exists ? 'Save' : 'Add supplier' }}</button>
        </div>
    </form>
@endsection
