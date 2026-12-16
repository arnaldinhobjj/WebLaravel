@extends('layouts.app')

@section('title', $equipment->exists ? 'Edit '.$equipment->label() : 'Add equipment')

@section('content')
    <a href="{{ $equipment->exists ? route('equipment.show', $equipment) : route('equipment.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $equipment->exists ? $equipment->label() : 'Equipment' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $equipment->exists ? 'Edit equipment' : 'Add equipment' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $equipment->exists ? route('equipment.update', $equipment) : route('equipment.store') }}" class="narrow-form">
        @csrf
        @if ($equipment->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Asset tag</span>
                    <input type="text" name="asset_tag" maxlength="30" required value="{{ old('asset_tag', $equipment->asset_tag) }}" placeholder="e.g. FV-0042" @error('asset_tag') aria-invalid="true" @enderror>
                    @error('asset_tag') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $equipment->name) }}" placeholder="e.g. Cordless drill" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Serial number <small>(optional)</small></span>
                    <input type="text" name="serial" maxlength="80" value="{{ old('serial', $equipment->serial) }}" @error('serial') aria-invalid="true" @enderror>
                    @error('serial') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Category</span>
                    <select name="category">
                        @foreach (\App\Models\Equipment::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('category', $equipment->category) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Status</span>
                    <select name="status">
                        @foreach (\App\Models\Equipment::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $equipment->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>With <small>(optional)</small></span>
                    <select name="assigned_to_id">
                        <option value="">Nobody</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('assigned_to_id', $equipment->assigned_to_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('assigned_to_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id', $equipment->building_id) === (string) $building->id)>{{ $building->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Place <small>(optional)</small></span>
                    <input type="text" name="location" maxlength="120" value="{{ old('location', $equipment->location) }}" placeholder="e.g. Tool store, shelf 3" @error('location') aria-invalid="true" @enderror>
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Bought on <small>(optional)</small></span>
                    <input type="date" name="purchased_on" value="{{ old('purchased_on', $equipment->purchased_on?->toDateString()) }}" @error('purchased_on') aria-invalid="true" @enderror>
                    @error('purchased_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Cost <small>(optional)</small></span>
                    <input type="text" inputmode="decimal" name="purchase_cost" maxlength="20" placeholder="0.00" value="{{ old('purchase_cost', $equipment->purchase_cost_cents === null ? '' : number_format($equipment->purchase_cost_cents / 100, 2, '.', '')) }}" @error('purchase_cost') aria-invalid="true" @enderror>
                    @error('purchase_cost') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Warranty until <small>(optional)</small></span>
                    <input type="date" name="warranty_ends_on" value="{{ old('warranty_ends_on', $equipment->warranty_ends_on?->toDateString()) }}" @error('warranty_ends_on') aria-invalid="true" @enderror>
                    @error('warranty_ends_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Calibrate every <small>(months, if it needs calibrating)</small></span>
                    <input type="number" name="calibration_every_months" min="1" max="60" value="{{ old('calibration_every_months', $equipment->calibration_every_months) }}" @error('calibration_every_months') aria-invalid="true" @enderror>
                    @error('calibration_every_months') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Useful life <small>(years, if not the category’s)</small></span>
                    <input type="number" name="useful_life_years" min="1" max="50" value="{{ old('useful_life_years', $equipment->useful_life_years) }}" placeholder="e.g. 4" @error('useful_life_years') aria-invalid="true" @enderror>
                    @error('useful_life_years') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Residual value <small>(worth at the end, optional)</small></span>
                    <input type="text" inputmode="decimal" name="residual" maxlength="20" placeholder="0.00" value="{{ old('residual', $equipment->residual_cents === null ? '' : number_format($equipment->residual_cents / 100, 2, '.', '')) }}" @error('residual') aria-invalid="true" @enderror>
                    @error('residual') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Disposed of on <small>(sold or scrapped, retired only)</small></span>
                    <input type="date" name="disposed_on" value="{{ old('disposed_on', $equipment->disposed_on?->toDateString()) }}" @error('disposed_on') aria-invalid="true" @enderror>
                    @error('disposed_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Sold for <small>(optional)</small></span>
                    <input type="text" inputmode="decimal" name="disposal_proceeds" maxlength="20" placeholder="0.00" value="{{ old('disposal_proceeds', $equipment->disposal_cents === null ? '' : number_format($equipment->disposal_cents / 100, 2, '.', '')) }}" @error('disposal_proceeds') aria-invalid="true" @enderror>
                    @error('disposal_proceeds') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Supplier <small>(optional)</small></span>
                <select name="supplier_id">
                    <option value="">None</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $equipment->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="5000">{{ old('notes', $equipment->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <x-custom-fields area="equipment" :record="$equipment" />
        <div class="form-actions">
            <a href="{{ $equipment->exists ? route('equipment.show', $equipment) : route('equipment.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $equipment->exists ? 'Save' : 'Add equipment' }}</button>
        </div>
    </form>
@endsection
