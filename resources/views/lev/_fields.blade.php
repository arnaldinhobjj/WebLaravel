<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $system?->reference) }}" placeholder="e.g. LEV 3" @error('reference', 'system') aria-invalid="true" @enderror>
        @error('reference', 'system') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Examined</span>
        <select name="exam_months">
            @foreach (\App\Models\LevSystem::EXAM_MONTHS as $months => $label)
                <option value="{{ $months }}" @selected((int) old('exam_months', $system?->exam_months ?? 14) === $months)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Name</span>
    <input type="text" name="name" maxlength="120" required value="{{ old('name', $system?->name) }}" placeholder="e.g. Welding bay extraction arms" @error('name', 'system') aria-invalid="true" @enderror>
    @error('name', 'system') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Takes away</span>
    <input type="text" name="controls" maxlength="160" required value="{{ old('controls', $system?->controls) }}" placeholder="e.g. Mild steel welding fume" @error('controls', 'system') aria-invalid="true" @enderror>
    @error('controls', 'system') <p class="field-error">{{ $message }}</p> @enderror
</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Building</span>
        <select name="building_id">
            <option value="">Not in a building on the list</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $system?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $system?->location) }}">
    </label>
</div>
<label class="field">
    <span>Design face velocity, m/s <small class="muted">(from commissioning, optional)</small></span>
    <input type="number" name="design_velocity" step="0.01" min="0.01" max="99.99" value="{{ old('design_velocity', $system?->design_velocity) }}" @error('design_velocity', 'system') aria-invalid="true" @enderror>
    @error('design_velocity', 'system') <p class="field-error">{{ $message }}</p> @enderror
</label>
