<label class="field">
    <span>Reference</span>
    <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $forklift?->reference) }}" placeholder="e.g. FLT 3" @error('reference', 'truck') aria-invalid="true" @enderror>
    @error('reference', 'truck') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Kind</span>
    <select name="kind">
        @foreach (\App\Models\Forklift::KINDS as $value => $label)
            <option value="{{ $value }}" @selected(old('kind', $forklift?->kind ?? 'counterbalance') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Make and model <small class="muted">(optional)</small></span>
    <input type="text" name="make_model" maxlength="80" value="{{ old('make_model', $forklift?->make_model) }}" placeholder="e.g. Linde E20 electric">
</label>
<label class="field">
    <span>Warehouse</span>
    <select name="warehouse_id">
        <option value="">Not in a warehouse on the list</option>
        @foreach ($warehouses as $warehouse)
            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $forklift?->warehouse_id) === (string) $warehouse->id)>{{ $warehouse->name }}</option>
        @endforeach
    </select>
</label>
