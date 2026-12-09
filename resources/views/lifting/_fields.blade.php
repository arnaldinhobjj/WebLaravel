<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $item?->reference) }}" placeholder="e.g. LE-01" @error('reference', 'item') aria-invalid="true" @enderror>
        @error('reference', 'item') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\LiftingEquipment::KINDS as $value => $label)
                <option value="{{ $value }}" @selected(old('kind', $item?->kind ?? 'forklift') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Name</span>
    <input type="text" name="name" maxlength="120" required value="{{ old('name', $item?->name) }}" placeholder="e.g. Reach truck, warehouse A" @error('name', 'item') aria-invalid="true" @enderror>
    @error('name', 'item') <p class="field-error">{{ $message }}</p> @enderror
</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Building</span>
        <select name="building_id">
            <option value="">Not in a building</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $item?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $item?->location) }}" placeholder="e.g. Loading bay 2">
    </label>
</div>
<div class="field-row field-row-2">
    <label class="field">
        <span>Safe working load (kg)</span>
        <input type="number" name="swl_kg" min="1" max="1000000" required value="{{ old('swl_kg', $item?->swl_kg) }}" @error('swl_kg', 'item') aria-invalid="true" @enderror>
        @error('swl_kg', 'item') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Examine</span>
        <select name="exam_months" @error('exam_months', 'item') aria-invalid="true" @enderror>
            @foreach (\App\Models\LiftingEquipment::EXAM_MONTHS as $months => $label)
                <option value="{{ $months }}" @selected((int) old('exam_months', $item?->exam_months ?? 12) === $months)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
@error('exam_months', 'item') <p class="field-error">{{ $message }}</p> @enderror
<label class="check"><input type="checkbox" name="lifts_people" value="1" @checked(old('lifts_people', $item?->lifts_people))> Lifts people</label>
<p class="muted small">Anything that lifts people, and lifting accessories such as slings and chains, must be examined every 6 months.</p>
