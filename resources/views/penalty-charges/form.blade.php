@extends('layouts.app')

@section('title', $charge->exists ? 'Edit penalty charge' : 'Record a penalty charge')

@section('content')
    <a href="{{ route('penalty-charges.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Penalty charges</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $charge->exists ? 'Edit penalty charge' : 'Record a penalty charge' }}</h2>
        </div>
    </div>

    @php $pounds = fn (?int $cents): ?string => $cents === null ? null : number_format($cents / 100, 2, '.', ''); @endphp
    <form method="POST" action="{{ $charge->exists ? route('penalty-charges.update', $charge) : route('penalty-charges.store') }}" class="narrow-form">
        @csrf
        @if ($charge->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Vehicle</span>
                    <select name="vehicle_id">
                        <option value="">Not one of ours / not listed</option>
                        @foreach ($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id', $charge->vehicle_id) === (string) $vehicle->id)>{{ $vehicle->registration }} · {{ $vehicle->make_model }}</option>
                        @endforeach
                    </select>
                    @error('vehicle_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Registration <small class="muted">(if not listed)</small></span>
                    <input type="text" name="registration" maxlength="12" value="{{ old('registration', $charge->vehicle_id ? null : $charge->registration) }}" @error('registration') aria-invalid="true" @enderror>
                    @error('registration') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Kind</span>
                    <select name="kind" required>
                        @foreach (\App\Models\PenaltyCharge::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected(old('kind', $charge->kind) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Issued by</span>
                    <input type="text" name="issuer" maxlength="120" required value="{{ old('issuer', $charge->issuer) }}" placeholder="e.g. Oxford City Council" @error('issuer') aria-invalid="true" @enderror>
                    @error('issuer') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Reference</span>
                    <input type="text" name="reference" maxlength="40" required value="{{ old('reference', $charge->reference) }}" @error('reference') aria-invalid="true" @enderror>
                    @error('reference') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Date of the offence</span>
                    <input type="date" name="issued_on" required max="{{ today()->toDateString() }}" value="{{ old('issued_on', $charge->issued_on?->toDateString()) }}" @error('issued_on') aria-invalid="true" @enderror>
                    @error('issued_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>What for</span>
                <input type="text" name="offence" maxlength="200" required value="{{ old('offence', $charge->offence) }}" placeholder="e.g. Parked in a loading bay" @error('offence') aria-invalid="true" @enderror>
                @error('offence') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Where <small class="muted">(optional)</small></span>
                    <input type="text" name="location" maxlength="150" value="{{ old('location', $charge->location) }}">
                </label>
                <label class="field">
                    <span>Who was driving <small class="muted">(they’re told)</small></span>
                    <select name="driver_id">
                        <option value="">Not known yet</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('driver_id', $charge->driver_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('driver_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Full amount (£)</span>
                    <input type="text" inputmode="decimal" name="amount" required value="{{ old('amount', $pounds($charge->amount_cents)) }}" @error('amount') aria-invalid="true" @enderror>
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Pay by <small class="muted">(optional)</small></span>
                    <input type="date" name="due_on" value="{{ old('due_on', $charge->due_on?->toDateString()) }}" @error('due_on') aria-invalid="true" @enderror>
                    @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Discounted amount (£) <small class="muted">(optional)</small></span>
                    <input type="text" inputmode="decimal" name="discounted" value="{{ old('discounted', $pounds($charge->discounted_cents)) }}" @error('discounted') aria-invalid="true" @enderror>
                    @error('discounted') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Discount until</span>
                    <input type="date" name="discount_until" value="{{ old('discount_until', $charge->discount_until?->toDateString()) }}" @error('discount_until') aria-invalid="true" @enderror>
                    @error('discount_until') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Status</span>
                    <select name="status" required>
                        @foreach (\App\Models\PenaltyCharge::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $charge->status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Paid on <small class="muted">(when paid)</small></span>
                    <input type="date" name="paid_on" max="{{ today()->toDateString() }}" value="{{ old('paid_on', $charge->paid_on?->toDateString()) }}" @error('paid_on') aria-invalid="true" @enderror>
                    @error('paid_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Amount paid (£) <small class="muted">(when paid)</small></span>
                    <input type="text" inputmode="decimal" name="paid" value="{{ old('paid', $pounds($charge->paid_cents)) }}" @error('paid') aria-invalid="true" @enderror>
                    @error('paid') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="check"><input type="hidden" name="recharged" value="0"><input type="checkbox" name="recharged" value="1" @checked(old('recharged', $charge->recharged))> Recharged to the driver</label>
            </div>
            <label class="field">
                <span>Notes <small class="muted">(appeal, correspondence)</small></span>
                <textarea name="notes" rows="3" maxlength="1000">{{ old('notes', $charge->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $charge->exists ? 'Save' : 'Record charge' }}</button>
        </div>
    </form>
@endsection
