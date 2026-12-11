<label class="field">
    <span>Reference</span>
    <input type="text" name="reference" maxlength="20" required value="{{ old('reference', $run?->reference) }}" placeholder="e.g. AISLE 4" @error('reference', 'run') aria-invalid="true" @enderror>
    @error('reference', 'run') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Warehouse</span>
    <select name="warehouse_id">
        <option value="">Not in a warehouse on the list</option>
        @foreach ($warehouses as $warehouse)
            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $run?->warehouse_id) === (string) $warehouse->id)>{{ $warehouse->name }}</option>
        @endforeach
    </select>
</label>
<label class="field">
    <span>Description <small class="muted">(optional)</small></span>
    <input type="text" name="description" maxlength="120" value="{{ old('description', $run?->description) }}" placeholder="e.g. Pallet racking, 8 bays × 4 levels, 1000 kg per level" @error('description', 'run') aria-invalid="true" @enderror>
    @error('description', 'run') <p class="field-error">{{ $message }}</p> @enderror
</label>
