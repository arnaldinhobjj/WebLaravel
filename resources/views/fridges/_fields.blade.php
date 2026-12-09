<div class="field-row field-row-2">
    <label class="field">
        <span>Name</span>
        <input type="text" name="name" maxlength="80" required value="{{ old('name', $fridge?->name) }}" placeholder="e.g. Canteen fridge 1" @error('name', 'fridge') aria-invalid="true" @enderror>
        @error('name', 'fridge') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\Fridge::KINDS as $value => $kind)
                <option value="{{ $value }}" @selected(old('kind', $fridge?->kind ?? 'fridge') === $value)>{{ $kind['label'] }}</option>
            @endforeach
        </select>
    </label>
</div>
<div class="field-row field-row-2">
    <label class="field">
        <span>Building</span>
        <select name="building_id">
            <option value="">Not in a building</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $fridge?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $fridge?->location) }}">
    </label>
</div>
<div class="field-row field-row-2">
    <label class="field">
        <span>Lowest safe °C <small class="muted">(blank for usual)</small></span>
        <input type="number" name="min_c" step="0.1" min="-40" max="40" value="{{ old('min_c', $fridge?->min_c) }}">
    </label>
    <label class="field">
        <span>Highest safe °C</span>
        <input type="number" name="max_c" step="0.1" min="-40" max="40" value="{{ old('max_c', $fridge?->max_c) }}" @error('max_c', 'fridge') aria-invalid="true" @enderror>
        @error('max_c', 'fridge') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
