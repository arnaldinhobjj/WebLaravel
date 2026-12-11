<fieldset class="field">
    <legend>Needs help with</legend>
    @php($ticked = $errors->hasBag('plan') ? (array) old('needs', []) : ($plan->needs ?? []))
    @foreach (\App\Models\EvacuationPlan::NEEDS as $value => $label)
        <label class="check"><input type="checkbox" name="needs[]" value="{{ $value }}" @checked(in_array($value, $ticked, true))> {{ $label }}</label>
    @endforeach
    @error('needs', 'plan') <p class="field-error">{{ $message }}</p> @enderror
</fieldset>
<div class="field-row field-row-2">
    <label class="field">
        <span>Usually works in</span>
        <select name="building_id">
            <option value="">Not in a building on the list</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $plan->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Floor or room <small class="muted">(optional)</small></span>
        <input type="text" name="location" maxlength="120" value="{{ old('location', $plan->location) }}">
    </label>
</div>
<label class="field">
    <span>How they know there’s an emergency <small class="muted">(optional)</small></span>
    <input type="text" name="alert" maxlength="300" value="{{ old('alert', $plan->alert) }}" placeholder="e.g. Vibrating pager; a buddy tells them in person">
</label>
<label class="field">
    <span>How they get out</span>
    <textarea name="route" rows="4" maxlength="500" required placeholder="The route, any refuge point, and who does what" @error('route', 'plan') aria-invalid="true" @enderror>{{ old('route', $plan->route) }}</textarea>
    @error('route', 'plan') <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Equipment <small class="muted">(optional)</small></span>
    <input type="text" name="equipment" maxlength="120" value="{{ old('equipment', $plan->equipment) }}" placeholder="e.g. Evacuation chair at stair 2, first floor">
</label>
<fieldset class="field">
    <legend>Buddies <small class="muted">(up to {{ \App\Models\EvacuationPlan::MAX_BUDDIES }})</small></legend>
    @php($chosen = array_map('strval', $errors->hasBag('plan') ? (array) old('buddies', []) : $plan->buddies->pluck('id')->all()))
    <select name="buddies[]" multiple size="5" aria-label="Buddies" @error('buddies', 'plan') aria-invalid="true" @enderror>
        @foreach ($people as $person)
            <option value="{{ $person->id }}" @selected(in_array((string) $person->id, $chosen, true))>{{ $person->name }}</option>
        @endforeach
    </select>
    @error('buddies', 'plan') <p class="field-error">{{ $message }}</p> @enderror
    @error('buddies.*', 'plan') <p class="field-error">{{ $message }}</p> @enderror
</fieldset>
<label class="field">
    <span>Temporary until <small class="muted">(for an injury or pregnancy; leave blank if lasting)</small></span>
    <input type="date" name="temporary_until" min="{{ today()->addDay()->toDateString() }}" value="{{ old('temporary_until', $plan->temporary_until?->toDateString()) }}" @error('temporary_until', 'plan') aria-invalid="true" @enderror>
    @error('temporary_until', 'plan') <p class="field-error">{{ $message }}</p> @enderror
</label>
