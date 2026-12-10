<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $station?->reference) }}" placeholder="e.g. EW-01 or SK-01" @error('reference', 'station') aria-invalid="true" @enderror>
        @error('reference', 'station') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\SafetyStation::KINDS as $value => $label)
                <option value="{{ $value }}" @selected(old('kind', $station?->kind ?? 'eyewash_bottles') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Building</span>
    <select name="building_id">
        <option value="">Not in a building</option>
        @foreach ($buildings as $building)
            <option value="{{ $building->id }}" @selected((string) old('building_id', $station?->building_id) === (string) $building->id)>{{ $building->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Where</span>
    <input type="text" name="location" maxlength="120" required value="{{ old('location', $station?->location) }}" placeholder="e.g. Battery charging bay" @error('location', 'station') aria-invalid="true" @enderror>
    @error('location', 'station') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Contents expire <small class="muted">(bottles or kit, if dated)</small></span>
    <input type="date" name="expires_on" value="{{ old('expires_on', $station?->expires_on?->toDateString()) }}">
</label>
