<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $unit?->reference) }}" placeholder="e.g. AC 4" @error('reference', 'unit') aria-invalid="true" @enderror>
        @error('reference', 'unit') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Refrigerant</span>
        <input type="text" name="refrigerant" maxlength="20" required list="fgas-refrigerants" value="{{ old('refrigerant', $unit?->refrigerant) }}" placeholder="e.g. R410A" @error('refrigerant', 'unit') aria-invalid="true" @enderror>
        @error('refrigerant', 'unit') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
<datalist id="fgas-refrigerants">
    @foreach (\App\Models\FgasUnit::REFRIGERANTS as $name => $gwp)
        <option value="{{ $name }}">GWP {{ number_format($gwp) }}</option>
    @endforeach
</datalist>
<label class="field">
    <span>Name</span>
    <input type="text" name="name" maxlength="120" required value="{{ old('name', $unit?->name) }}" placeholder="e.g. Server room air conditioning" @error('name', 'unit') aria-invalid="true" @enderror>
    @error('name', 'unit') <p class="field-error">{{ $message }}</p> @enderror
</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Holds, kg</span>
        <input type="number" name="charge_kg" step="0.01" min="0.01" max="999999" required value="{{ old('charge_kg', $unit?->charge_kg) }}" @error('charge_kg', 'unit') aria-invalid="true" @enderror>
        @error('charge_kg', 'unit') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>GWP <small class="muted">(filled in for common ones)</small></span>
        <input type="number" name="gwp" min="1" max="30000" value="{{ old('gwp', $unit?->gwp) }}" @error('gwp', 'unit') aria-invalid="true" @enderror>
        @error('gwp', 'unit') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
<label class="check"><input type="hidden" name="has_leak_detection" value="0"><input type="checkbox" name="has_leak_detection" value="1" @checked(old('has_leak_detection', $unit?->has_leak_detection))> <span>Automatic leak detection fitted <small class="muted">(halves how often it’s checked)</small></span></label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Building</span>
        <select name="building_id">
            <option value="">Not in a building on the list</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $unit?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $unit?->location) }}">
    </label>
</div>
