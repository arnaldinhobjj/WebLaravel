<div class="field-row field-row-2">
    <label class="field">
        <span>Asset code</span>
        <input type="text" name="asset_code" maxlength="20" required value="{{ old('asset_code', $appliance?->asset_code) }}" placeholder="e.g. PAT-0001" @error('asset_code', 'appliance') aria-invalid="true" @enderror>
        @error('asset_code', 'appliance') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Retest</span>
        <select name="retest_months">
            @foreach (\App\Models\PatAppliance::RETEST_MONTHS as $months => $label)
                <option value="{{ $months }}" @selected((int) old('retest_months', $appliance?->retest_months ?? 12) === $months)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>What it is</span>
    <input type="text" name="description" maxlength="120" required value="{{ old('description', $appliance?->description) }}" placeholder="e.g. Kettle, canteen" @error('description', 'appliance') aria-invalid="true" @enderror>
    @error('description', 'appliance') <p class="field-error">{{ $message }}</p> @enderror
</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Building</span>
        <select name="building_id">
            <option value="">Not in a building</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $appliance?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $appliance?->location) }}">
    </label>
</div>
