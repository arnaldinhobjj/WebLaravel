<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $defibrillator?->reference) }}" placeholder="e.g. AED-01" @error('reference', 'defibrillator') aria-invalid="true" @enderror>
        @error('reference', 'defibrillator') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Make and model <small class="muted">(optional)</small></span>
        <input type="text" name="model" maxlength="80" value="{{ old('model', $defibrillator?->model) }}">
    </label>
</div>
<label class="field">
    <span>Building</span>
    <select name="building_id">
        <option value="">Not in a building</option>
        @foreach ($buildings as $building)
            <option value="{{ $building->id }}" @selected((string) old('building_id', $defibrillator?->building_id) === (string) $building->id)>{{ $building->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Where</span>
    <input type="text" name="location" maxlength="120" required value="{{ old('location', $defibrillator?->location) }}" placeholder="e.g. Reception, by the lifts" @error('location', 'defibrillator') aria-invalid="true" @enderror>
    @error('location', 'defibrillator') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="check"><input type="checkbox" name="outside" value="1" @checked(old('outside', $defibrillator?->outside))> In an outside cabinet the public can use</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Pads expire</span>
        <input type="date" name="pads_expire_on" value="{{ old('pads_expire_on', $defibrillator?->pads_expire_on?->toDateString()) }}">
    </label>
    <label class="field">
        <span>Battery expires</span>
        <input type="date" name="battery_expires_on" value="{{ old('battery_expires_on', $defibrillator?->battery_expires_on?->toDateString()) }}">
    </label>
</div>
