<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $door?->reference) }}" placeholder="e.g. FD-01" @error('reference', 'door') aria-invalid="true" @enderror>
        @error('reference', 'door') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Rating</span>
        <select name="rating">
            @foreach (\App\Models\FireDoor::RATINGS as $value => $label)
                <option value="{{ $value }}" @selected(old('rating', $door?->rating ?? 'FD30') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Building</span>
    <select name="building_id">
        <option value="">Not in a building</option>
        @foreach ($buildings as $building)
            <option value="{{ $building->id }}" @selected((string) old('building_id', $door?->building_id) === (string) $building->id)>{{ $building->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Where</span>
    <input type="text" name="location" maxlength="120" required value="{{ old('location', $door?->location) }}" placeholder="e.g. Stair 1, first floor landing" @error('location', 'door') aria-invalid="true" @enderror>
    @error('location', 'door') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Inspect</span>
    <select name="inspect_months">
        @foreach (\App\Models\FireDoor::INSPECT_MONTHS as $months => $label)
            <option value="{{ $months }}" @selected((int) old('inspect_months', $door?->inspect_months ?? 6) === $months)>{{ $label }}</option>
        @endforeach
    </select>
</label>
