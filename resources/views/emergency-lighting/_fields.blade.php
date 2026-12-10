<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $light?->reference) }}" placeholder="e.g. EL-01" @error('reference', 'light') aria-invalid="true" @enderror>
        @error('reference', 'light') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\EmergencyLight::KINDS as $value => $label)
                <option value="{{ $value }}" @selected(old('kind', $light?->kind ?? 'non_maintained') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Building</span>
    <select name="building_id">
        <option value="">Not in a building</option>
        @foreach ($buildings as $building)
            <option value="{{ $building->id }}" @selected((string) old('building_id', $light?->building_id) === (string) $building->id)>{{ $building->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Where</span>
    <input type="text" name="location" maxlength="120" required value="{{ old('location', $light?->location) }}" placeholder="e.g. Ground floor, stair 2" @error('location', 'light') aria-invalid="true" @enderror>
    @error('location', 'light') <p class="field-error">{{ $message }}</p> @enderror
</label>
