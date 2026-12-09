{{-- Log a reading for $fridge; opens itself again when the reading was refused. --}}
@php $bag = $errors->getBag('reading'.$fridge->id); @endphp
<details class="action-done" @if ($bag->any()) open @endif>
    <summary class="btn btn-sm btn-primary">Log reading</summary>
    <form method="POST" action="{{ route('fridges.readings.store', $fridge) }}" class="action-done-form fridge-log-form">
        @csrf
        <label class="field"><span>Temperature °C</span>
            <input type="number" name="temperature_c" step="0.1" min="-40" max="40" required value="{{ $bag->any() ? old('temperature_c') : '' }}" aria-label="Temperature of {{ $fridge->name }}">
            @if ($bag->has('temperature_c')) <p class="field-error">{{ $bag->first('temperature_c') }}</p> @endif
        </label>
        <label class="field"><span>Action <small class="muted">(if out of {{ $fridge->range() }})</small></span>
            <input type="text" name="action" maxlength="300" value="{{ $bag->any() ? old('action') : '' }}">
            @if ($bag->has('action')) <p class="field-error">{{ $bag->first('action') }}</p> @endif
        </label>
        <button type="submit" class="btn btn-sm btn-primary">Save</button>
    </form>
</details>
