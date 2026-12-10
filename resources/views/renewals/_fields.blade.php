@php($bag = $bag ?? 'default')
<div class="field-row field-row-2">
    <label class="field">
        <span>Kind</span>
        <select name="kind" required>
            @foreach (\App\Models\ItRenewal::KINDS as $key => $label)
                <option value="{{ $key }}" @selected(old('kind', $renewal?->kind ?? 'domain') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">
        <span>Runs out on</span>
        <input type="date" name="expires_on" required value="{{ old('expires_on', $renewal?->expires_on?->toDateString()) }}" @error('expires_on', $bag) aria-invalid="true" @enderror>
        @error('expires_on', $bag) <p class="field-error">{{ $message }}</p> @enderror
    </label>
</div>
<label class="field">
    <span>Domain, or what the certificate is for</span>
    <input type="text" name="name" required maxlength="150" value="{{ old('name', $renewal?->name) }}" placeholder="e.g. fortvale.co.uk or *.fortvale.co.uk" @error('name', $bag) aria-invalid="true" @enderror>
    @error('name', $bag) <p class="field-error">{{ $message }}</p> @enderror
</label>
<label class="field">
    <span>Registrar or issuer <small class="muted">(optional)</small></span>
    <input type="text" name="provider" maxlength="100" value="{{ old('provider', $renewal?->provider) }}">
</label>
<label class="field">
    <span>Used for <small class="muted">(optional)</small></span>
    <input type="text" name="used_for" maxlength="500" value="{{ old('used_for', $renewal?->used_for) }}" placeholder="e.g. website, email, VPN">
</label>
<label class="field">
    <span>Who renews it <small class="muted">(optional)</small></span>
    <select name="owner_id">
        <option value="">—</option>
        @foreach ($people as $person)
            <option value="{{ $person->id }}" @selected((string) old('owner_id', $renewal?->owner_id) === (string) $person->id)>{{ $person->name }}</option>
        @endforeach
    </select>
</label>
<label class="check"><input type="hidden" name="auto_renews" value="0"><input type="checkbox" name="auto_renews" value="1" @checked(old('auto_renews', $renewal?->auto_renews))> Renews by itself</label>
