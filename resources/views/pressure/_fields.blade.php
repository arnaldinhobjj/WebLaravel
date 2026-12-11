<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $system?->reference) }}" placeholder="e.g. PS 2" @error('reference', 'system') aria-invalid="true" @enderror>
        @error('reference', 'system') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Kind</span>
        <select name="kind">
            @foreach (\App\Models\PressureSystem::KINDS as $key => $label)
                <option value="{{ $key }}" @selected(old('kind', $system?->kind) === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Name</span>
    <input type="text" name="name" maxlength="120" required value="{{ old('name', $system?->name) }}" placeholder="e.g. Workshop compressor and receiver" @error('name', 'system') aria-invalid="true" @enderror>
    @error('name', 'system') <p class="field-error">{{ $message }}</p> @enderror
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
    <span>Safe operating limit, bar <small class="muted">(optional)</small></span>
    <input type="number" name="safe_limit_bar" step="0.01" min="0.1" max="99999" value="{{ old('safe_limit_bar', $system?->safe_limit_bar) }}" @error('safe_limit_bar', 'system') aria-invalid="true" @enderror>
    @error('safe_limit_bar', 'system') <p class="field-error">{{ $message }}</p> @enderror
</label>
<fieldset class="field">
    <legend>Written scheme of examination</legend>
    <div class="field-row field-row-2">
        <label class="field">
            <span>Reference</span>
            <input type="text" name="scheme_ref" maxlength="40" value="{{ old('scheme_ref', $system?->scheme_ref) }}" @error('scheme_ref', 'system') aria-invalid="true" @enderror>
            @error('scheme_ref', 'system') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Drawn up on</span>
            <input type="date" name="scheme_on" max="{{ today()->toDateString() }}" value="{{ old('scheme_on', $system?->scheme_on?->toDateString()) }}" @error('scheme_on', 'system') aria-invalid="true" @enderror>
            @error('scheme_on', 'system') <p class="field-error">{{ $message }}</p> @enderror
        </label>
    </div>
    <label class="field">
        <span>By <small class="muted">(the competent person)</small></span>
        <input type="text" name="scheme_by" maxlength="120" value="{{ old('scheme_by', $system?->scheme_by) }}" @error('scheme_by', 'system') aria-invalid="true" @enderror>
        @error('scheme_by', 'system') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Examined</span>
        <select name="exam_months">
            @foreach (\App\Models\PressureSystem::EXAM_MONTHS as $months => $label)
                <option value="{{ $months }}" @selected((int) old('exam_months', $system?->exam_months ?? 14) === $months)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</fieldset>
