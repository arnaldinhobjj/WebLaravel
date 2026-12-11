<form method="POST" action="{{ route('building-certificates.store') }}" class="card" enctype="multipart/form-data">
    @csrf
    <h3 class="sub-title">{{ $heading }}</h3>
    <label class="field">
        <span>Building</span>
        <select name="building_id" required @error('building_id', 'certificate') aria-invalid="true" @enderror>
            <option value="">Choose…</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $preset?->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
        @error('building_id', 'certificate') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Certificate</span>
        <select name="kind">
            @foreach (\App\Models\BuildingCertificate::KINDS as $value => $kind)
                <option value="{{ $value }}" @selected(old('kind', $preset?->kind ?? 'gas_safety') === $value)>{{ $kind['label'] }}</option>
            @endforeach
        </select>
    </label>
    <div class="field-row field-row-2">
        <label class="field">
            <span>Issued</span>
            <input type="date" name="issued_on" required max="{{ today()->toDateString() }}" value="{{ old('issued_on', today()->toDateString()) }}" @error('issued_on', 'certificate') aria-invalid="true" @enderror>
            @error('issued_on', 'certificate') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Expires <small class="muted">(blank: usual period)</small></span>
            <input type="date" name="expires_on" value="{{ old('expires_on') }}" @error('expires_on', 'certificate') aria-invalid="true" @enderror>
            @error('expires_on', 'certificate') <p class="field-error">{{ $message }}</p> @enderror
        </label>
    </div>
    <div class="field-row field-row-2">
        <label class="field">
            <span>Reference <small class="muted">(optional)</small></span>
            <input type="text" name="reference" maxlength="60" value="{{ old('reference') }}">
        </label>
        <label class="field">
            <span>Issued by <small class="muted">(optional)</small></span>
            <input type="text" name="issued_by" maxlength="120" value="{{ old('issued_by', $preset?->issued_by) }}" placeholder="Engineer or company">
        </label>
    </div>
    <fieldset class="field">
        <legend>Outcome</legend>
        <label class="check"><input type="radio" name="outcome" value="satisfactory" @checked(old('outcome', 'satisfactory') === 'satisfactory')> Satisfactory</label>
        <label class="check"><input type="radio" name="outcome" value="unsatisfactory" @checked(old('outcome') === 'unsatisfactory')> Unsatisfactory: work needed</label>
    </fieldset>
    <label class="field">
        <span>Notes <small class="muted">(say what was found if unsatisfactory)</small></span>
        <textarea name="notes" rows="2" maxlength="500" @error('notes', 'certificate') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
        @error('notes', 'certificate') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Certificate file <small class="muted">(any document or photo, not a program; optional)</small></span>
        <input type="file" name="file" @error('file', 'certificate') aria-invalid="true" @enderror>
        @error('file', 'certificate') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <button type="submit" class="btn btn-primary">Record</button>
</form>
