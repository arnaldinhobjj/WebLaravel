@extends('layouts.app')

@section('title', $visit->exists ? 'Edit contractor visit' : 'Sign in a contractor')

@section('content')
    <a href="{{ route('contractors.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Contractors on site</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $visit->exists ? 'Edit contractor visit' : 'Sign in a contractor' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $visit->exists ? route('contractors.update', $visit) : route('contractors.store') }}" class="narrow-form">
        @csrf
        @if ($visit->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Supplier <small class="muted">(if they’re one of ours)</small></span>
                    <select name="supplier_id">
                        <option value="">Not a supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $visit->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @if (! $visit->exists && $requiredDocuments = \App\Support\ContractorDocuments::required())
                        <small class="muted">Suppliers need these in date: {{ collect($requiredDocuments)->map(fn ($type) => \App\Models\SupplierCertificate::TYPES[$type])->implode(', ') }}.</small>
                    @endif
                    @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Company</span>
                    <input type="text" name="company" maxlength="120" value="{{ old('company', $visit->company) }}" placeholder="Left blank, the supplier’s name" @error('company') aria-invalid="true" @enderror>
                    @error('company') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name of whoever is in charge</span>
                    <input type="text" name="contact_name" maxlength="120" required value="{{ old('contact_name', $visit->contact_name) }}" @error('contact_name') aria-invalid="true" @enderror>
                    @error('contact_name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Mobile <small class="muted">(optional)</small></span>
                    <input type="tel" name="phone" maxlength="40" value="{{ old('phone', $visit->phone) }}">
                    @error('phone') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>People in the team</span>
                    <input type="number" name="headcount" min="1" max="{{ \App\Models\ContractorVisit::MAX_HEADCOUNT }}" required value="{{ old('headcount', $visit->headcount) }}" @error('headcount') aria-invalid="true" @enderror>
                    @error('headcount') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Looked after by</span>
                    <select name="host_id" required @error('host_id') aria-invalid="true" @enderror>
                        <option value="">Choose…</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('host_id', $visit->host_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('host_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Work</span>
                <input type="text" name="work" maxlength="300" required value="{{ old('work', $visit->work) }}" placeholder="e.g. Servicing the boilers" @error('work') aria-invalid="true" @enderror>
                @error('work') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building <small class="muted">(optional)</small></span>
                    <select name="building_id">
                        <option value="">Across the site</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id', $visit->building_id) === (string) $building->id)>{{ $building->name }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Where <small class="muted">(optional)</small></span>
                    <input type="text" name="location" maxlength="120" value="{{ old('location', $visit->location) }}" placeholder="e.g. Plant room">
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            @if ($visit->exists)
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Signed in</span>
                        <input type="datetime-local" name="signed_in_at" required value="{{ old('signed_in_at', $visit->signed_in_at?->format('Y-m-d\TH:i')) }}" @error('signed_in_at') aria-invalid="true" @enderror>
                        @error('signed_in_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Signed out <small class="muted">(blank while on site)</small></span>
                        <input type="datetime-local" name="signed_out_at" value="{{ old('signed_out_at', $visit->signed_out_at?->format('Y-m-d\TH:i')) }}" @error('signed_out_at') aria-invalid="true" @enderror>
                        @error('signed_out_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            @endif
            <label class="field">
                <span>Expected to leave <small class="muted">(optional)</small></span>
                <input type="datetime-local" name="expected_out_at" value="{{ old('expected_out_at', $visit->expected_out_at?->format('Y-m-d\TH:i')) }}" @error('expected_out_at') aria-invalid="true" @enderror>
                @error('expected_out_at') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @unless ($visit->exists)
                <label class="check"><input type="checkbox" name="rams_checked" value="1" @checked(old('rams_checked'))> I’ve checked their risk assessment and method statement</label>
                @error('rams_checked') <p class="field-error">{{ $message }}</p> @enderror
                <label class="check"><input type="checkbox" name="inducted" value="1" @checked(old('inducted'))> <span>They’ve had a site induction <small class="muted">(not needed if one is on record)</small></span></label>
                @error('inducted') <p class="field-error">{{ $message }}</p> @enderror
                <label class="check"><input type="checkbox" name="insurance_seen" value="1" @checked(old('insurance_seen'))> <span>I’ve seen their public liability insurance <small class="muted">(not needed if it’s on record for the supplier and they’re from that company, or a subcontractor the supplier’s cover includes)</small></span></label>
                @error('insurance_seen') <p class="field-error">{{ $message }}</p> @enderror
            @else
                <label class="check"><input type="checkbox" name="insurance_seen" value="1" @checked(old('insurance_seen'))> <span>I’ve seen their public liability insurance <small class="muted">(only needed if you change who they’re from and there’s none on record)</small></span></label>
                @error('insurance_seen') <p class="field-error">{{ $message }}</p> @enderror
            @endunless
            <label class="field">
                <span>Notes <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="2" maxlength="500">{{ old('notes', $visit->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $visit->exists ? 'Save' : 'Sign in' }}</button>
        </div>
    </form>
@endsection
