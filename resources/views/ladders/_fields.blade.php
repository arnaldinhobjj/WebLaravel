<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $ladder?->reference) }}" placeholder="e.g. LAD-01" @error('reference', 'ladder') aria-invalid="true" @enderror>
        @error('reference', 'ladder') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\Ladder::KINDS as $value => $label)
                <option value="{{ $value }}" @selected(old('kind', $ladder?->kind ?? 'stepladder') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Building</span>
    <select name="building_id">
        <option value="">Not in a building</option>
        @foreach ($buildings as $building)
            <option value="{{ $building->id }}" @selected((string) old('building_id', $ladder?->building_id) === (string) $building->id)>{{ $building->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Kept <small class="muted">(optional)</small></span>
    <input type="text" name="location" maxlength="120" value="{{ old('location', $ladder?->location) }}" placeholder="e.g. Cleaners’ cupboard, ground floor" @error('location', 'ladder') aria-invalid="true" @enderror>
    @error('location', 'ladder') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Inspect</span>
    <select name="inspect_months">
        @foreach (\App\Models\Ladder::INSPECT_MONTHS as $months => $label)
            <option value="{{ $months }}" @selected((int) old('inspect_months', $ladder?->inspect_months ?? 6) === $months)>{{ $label }}</option>
        @endforeach
    </select>
</label>
