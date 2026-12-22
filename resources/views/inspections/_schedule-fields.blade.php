<div class="field-row">
    <label class="field">
        <span>Checklist</span>
        <select name="inspection_template_id" required>
            @foreach ($templates as $template)
                <option value="{{ $template->id }}" @selected((string) old('inspection_template_id', $schedule->inspection_template_id) === (string) $template->id)>{{ $template->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Building <small>(optional)</small></span>
        <select name="building_id">
            <option value="">None</option>
            @foreach ($buildings as $building)
                <option value="{{ $building->id }}" @selected((string) old('building_id', $schedule->building_id) === (string) $building->id)>{{ $building->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Where <small>(optional)</small></span>
        <input type="text" name="location" maxlength="160" value="{{ old('location', $schedule->location) }}" placeholder="e.g. Canteen">
    </label>
</div>
<div class="field-row">
    <label class="field">
        <span>Every</span>
        <span class="field-inline">
            <input type="number" name="interval" min="1" max="365" required value="{{ old('interval', $schedule->interval) }}" aria-label="How many">
            <select name="unit" aria-label="Days, weeks, months or years">
                @foreach (\App\Models\InspectionSchedule::UNITS as $unit => $label)
                    <option value="{{ $unit }}" @selected(old('unit', $schedule->unit) === $unit)>{{ $label }}</option>
                @endforeach
            </select>
        </span>
        @error('interval') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>{{ $schedule->exists ? 'Next due' : 'First due' }}</span>
        @if ($schedule->exists)
            <input type="hidden" name="shown_due_on" value="{{ old('shown_due_on', $schedule->next_due_on->toDateString()) }}">
        @endif
        <input type="date" name="next_due_on" required value="{{ old('next_due_on', $schedule->next_due_on->toDateString()) }}">
        @error('next_due_on') <p class="field-error">{{ $message }}</p> @enderror
    </label>
    <label class="field">
        <span>Who does it</span>
        <select name="assignee_id">
            <option value="">Anyone who inspects</option>
            @foreach ($people as $person)
                <option value="{{ $person->id }}" @selected((string) old('assignee_id', $schedule->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
            @endforeach
        </select>
    </label>
</div>
