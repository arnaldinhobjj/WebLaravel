@php($bag = $bag ?? 'default')
<label class="field">
    <span>Name</span>
    <input type="text" name="name" required maxlength="100" value="{{ old('name', $job?->name) }}" placeholder="e.g. WMS database" @error('name', $bag) aria-invalid="true" @enderror>
    @error('name', $bag) <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>What it backs up</span>
    <input type="text" name="covers" required maxlength="300" value="{{ old('covers', $job?->covers) }}" @error('covers', $bag) aria-invalid="true" @enderror>
    @error('covers', $bag) <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Where it goes</span>
    <input type="text" name="destination" required maxlength="150" value="{{ old('destination', $job?->destination) }}" placeholder="e.g. NAS in the server room, cloud storage" @error('destination', $bag) aria-invalid="true" @enderror>
    @error('destination', $bag) <p class="field-error">{{ $message }}</p> @enderror
</label>
<div class="field-row field-row-2">
    <label class="field">
        <span>Runs</span>
        <select name="frequency" required>
            @foreach (\App\Models\BackupJob::FREQUENCIES as $key => $label)
                <option value="{{ $key }}" @selected(old('frequency', $job?->frequency ?? 'daily') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Test a restore every (months)</span>
        <input type="number" name="restore_test_every_months" required min="1" max="24" value="{{ old('restore_test_every_months', $job?->restore_test_every_months ?? 3) }}">
    </label>
</div>
<label class="field">
    <span>Looked after by <small class="muted">(optional)</small></span>
    <select name="owner_id">
        <option value="">—</option>
        @foreach ($people as $person)
            <option value="{{ $person->id }}" @selected((string) old('owner_id', $job?->owner_id) === (string) $person->id)>{{ $person->name }}</option>
        @endforeach
    </select>
</label>
<label class="check"><input type="hidden" name="offsite" value="0"><input type="checkbox" name="offsite" value="1" @checked(old('offsite', $job?->offsite))> A copy is kept off site</label>
