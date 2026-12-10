<div class="field-row field-row-2">
    <label class="field">
        <span>Reference</span>
        <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $item?->reference) }}" placeholder="e.g. ACM-01" @error('reference', 'item') aria-invalid="true" @enderror>
        @error('reference', 'item') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Identified</span>
        <select name="identified">
            @foreach (\App\Models\AsbestosItem::IDENTIFIED as $value => $label)
                <option value="{{ $value }}" @selected(old('identified', $item?->identified ?? 'presumed') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Material</span>
    <input type="text" name="material" maxlength="120" required value="{{ old('material', $item?->material) }}" placeholder="e.g. Vinyl floor tiles" @error('material', 'item') aria-invalid="true" @enderror>
    @error('material', 'item') <p class="field-error">{{ $message }}</p> @enderror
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
        <span>Where</span>
        <input type="text" name="location" maxlength="120" required value="{{ old('location', $item?->location) }}" placeholder="e.g. Plant room ceiling" @error('location', 'item') aria-invalid="true" @enderror>
        @error('location', 'item') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
<div class="field-row field-row-2">
    <label class="field">
        <span>Condition when found</span>
        <select name="condition">
            @foreach (\App\Models\AsbestosItem::CONDITIONS as $value => $label)
                <option value="{{ $value }}" @selected(old('condition', $item?->condition ?? 'good') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Risk</span>
        <select name="risk">
            @foreach (\App\Models\AsbestosItem::RISKS as $value => $label)
                <option value="{{ $value }}" @selected(old('risk', $item?->risk ?? 'low') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
</div>
<label class="field">
    <span>Re-inspect</span>
    <select name="reinspect_months">
        @foreach (\App\Models\AsbestosItem::REINSPECT_MONTHS as $months => $label)
            <option value="{{ $months }}" @selected((int) old('reinspect_months', $item?->reinspect_months ?? 12) === $months)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Action <small class="muted">(optional)</small></span>
    <input type="text" name="action" maxlength="160" value="{{ old('action', $item?->action) }}" placeholder="e.g. Manage in place, labelled">
</label>
