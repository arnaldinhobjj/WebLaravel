{{-- The visit's details, shared by the register form and the edit page. --}}
<div class="field-row">
    <label class="field">
        <span>Visitor’s name</span>
        <input type="text" name="name" maxlength="120" required value="{{ old('name', $visitor?->name) }}" @error('name') aria-invalid="true" @enderror>
        @error('name') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Company <small>(optional)</small></span>
        <input type="text" name="company" maxlength="120" value="{{ old('company', $visitor?->company) }}" @error('company') aria-invalid="true" @enderror>
        @error('company') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Host <small>(gets an email on arrival)</small></span>
        <select name="host_id">
            <option value="">Nobody in particular</option>
            @foreach ($hosts as $host)
                <option value="{{ $host->id }}" @selected((string) old('host_id', $visitor?->host_id ?? ($visitor ? null : $me->id)) === (string) $host->id)>{{ $host->name }}</option>
            @endforeach
        </select>
        @error('host_id') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
<div class="field-row">
    <label class="field">
        <span>Purpose <small>(optional)</small></span>
        <input type="text" name="purpose" maxlength="500" value="{{ old('purpose', $visitor?->purpose) }}" placeholder="e.g. Boiler service" @error('purpose') aria-invalid="true" @enderror>
        @error('purpose') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Expected <small>(optional)</small></span>
        <input type="datetime-local" name="expected_at" value="{{ old('expected_at', $visitor?->expected_at?->format('Y-m-d\TH:i')) }}" @error('expected_at') aria-invalid="true" @enderror>
        @error('expected_at') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Visitor’s email <small>(optional, for their pass)</small></span>
        <input type="email" name="email" maxlength="190" value="{{ old('email', $visitor?->email) }}" autocomplete="off" @error('email') aria-invalid="true" @enderror>
        @error('email') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Badge <small>(optional)</small></span>
        <input type="text" name="badge" maxlength="50" value="{{ old('badge', $visitor?->badge) }}" placeholder="e.g. V-104" @error('badge') aria-invalid="true" @enderror>
        @error('badge') <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
