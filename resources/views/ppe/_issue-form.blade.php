<form method="POST" action="{{ route('ppe.store') }}" class="card">
    @csrf
    <input type="hidden" name="back_to_person" value="{{ $backToPerson ?? '' }}">
    <h3 class="sub-title">Issue PPE</h3>
    @if (isset($fixedPerson))
        <input type="hidden" name="user_id" value="{{ $fixedPerson->id }}">
    @else
        <label class="field">
            <span>To</span>
            <select name="user_id" required>
                <option value="">Choose…</option>
                @foreach ($people as $person)
                    <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                @endforeach
            </select>
            @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
        </label>
    @endif
    <label class="field">
        <span>Item</span>
        <select name="kind" required>
            @foreach (\App\Models\PpeIssue::KINDS as $value => $kind)
                <option value="{{ $value }}" @selected(old('kind') === $value)>{{ $kind['label'] }}{{ $kind['months'] ? ' · '.$kind['months'].' months' : '' }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Make or model <small>(optional)</small></span>
        <input type="text" name="description" maxlength="80" value="{{ old('description') }}" placeholder="e.g. Dewalt Titanium S3">
    </label>
    <div class="field-row field-row-2">
        <label class="field">
            <span>Size <small>(optional)</small></span>
            <input type="text" name="size" maxlength="20" value="{{ old('size') }}" placeholder="e.g. 9 or XL">
        </label>
        <label class="field">
            <span>How many</span>
            <input type="number" name="quantity" min="1" max="500" required value="{{ old('quantity', 1) }}">
        </label>
    </div>
    <div class="field-row field-row-2">
        <label class="field">
            <span>Issued</span>
            <input type="date" name="issued_on" required max="{{ today()->toDateString() }}" value="{{ old('issued_on', today()->toDateString()) }}">
            @error('issued_on') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Replace by</span>
            <input type="date" name="replace_by" value="{{ old('replace_by') }}" @error('replace_by') aria-invalid="true" @enderror>
            @error('replace_by') <p class="field-error">{{ $message }}</p> @enderror
        </label>
    </div>
    <p class="muted small">Leave <em>Replace by</em> empty to use the usual life of the item.</p>
    <label class="field">
        <span>Note <small>(optional)</small></span>
        <input type="text" name="note" maxlength="200" value="{{ old('note') }}">
    </label>
    <button type="submit" class="btn btn-primary">Issue</button>
</form>
