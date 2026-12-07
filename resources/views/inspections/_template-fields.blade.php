<label class="field">
    <span>Name</span>
    <input type="text" name="name" maxlength="120" required value="{{ old('name', $template->name) }}" placeholder="e.g. Monthly first aid kit check" @error('name') aria-invalid="true" @enderror>
    @error('name') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Description <small>(optional)</small></span>
    <input type="text" name="description" maxlength="300" value="{{ old('description', $template->description) }}">
</label>
<label class="field">
    <span>Items, one per line</span>
    <textarea name="items_text" rows="10" required @error('items_text') aria-invalid="true" @enderror placeholder="Kit is in its marked place&#10;Seal intact&#10;Nothing past its date">{{ old('items_text', implode("\n", $template->items ?? [])) }}</textarea>
    @error('items_text') <p class="field-error">{{ $message }}</p> @enderror
</label>
