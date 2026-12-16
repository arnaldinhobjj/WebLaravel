{{-- RIDDOR: investigators decide whether HSE must be told, and record when it was. --}}
@php $riddor = $incident->riddor_category ? \App\Models\Incident::RIDDOR[$incident->riddor_category] : null; @endphp
@if ($canInvestigate)
    <section class="card riddor" id="riddor" aria-labelledby="riddor-title">
        <h3 class="sub-title" id="riddor-title">Report to HSE (RIDDOR)? @include('incidents._riddor-pill')</h3>
        <form method="POST" action="{{ route('incidents.riddor.update', $incident) }}">
            @csrf
            @method('PUT')
            <fieldset class="riddor-choices">
                <legend class="muted small">Pick what happened. If more than one fits, pick the most serious.</legend>
                @foreach (\App\Models\Incident::RIDDOR as $key => $option)
                    <label class="check riddor-choice">
                        <input type="radio" name="riddor_category" value="{{ $key }}" required @checked(old('riddor_category', $incident->riddor_category) === $key)>
                        <span><strong>{{ $option['label'] }}</strong>@if ($option['days']) <span class="muted small">· report within {{ $option['days'] }} days</span>@endif<br><span class="muted small">{{ $option['help'] }}</span></span>
                    </label>
                @endforeach
                @error('riddor_category') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            @if ($riddor && $incident->riddor_category !== 'none')
                <p class="notice">
                    @if ($incident->riddorDueOn())
                        HSE must receive the report by <strong>{{ $incident->riddorDueOn()->format('l j F') }}</strong>.
                    @endif
                    <a href="{{ \App\Models\Incident::RIDDOR_REPORT_URL }}" target="_blank" rel="noopener noreferrer">Report it on the HSE website</a>, then note the date and HSE’s reference here.
                </p>
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Reported to HSE on</span>
                        <input type="date" name="riddor_reported_on" value="{{ old('riddor_reported_on', $incident->riddor_reported_on?->toDateString()) }}" max="{{ today()->toDateString() }}" @error('riddor_reported_on') aria-invalid="true" @enderror>
                        @error('riddor_reported_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>HSE reference</span>
                        <input type="text" name="riddor_reference" maxlength="40" value="{{ old('riddor_reference', $incident->riddor_reference) }}">
                    </label>
                </div>
            @endif
            <button type="submit" class="btn">Save</button>
        </form>
    </section>
@elseif ($riddor && $incident->riddor_category !== 'none')
    <section class="card riddor" id="riddor">
        <h3 class="sub-title">Reportable to HSE (RIDDOR)</h3>
        <p>{{ $riddor['label'] }}. @if ($incident->riddor_reported_on) Reported {{ $incident->riddor_reported_on->format('j M Y') }}. @else Not reported yet. @endif</p>
    </section>
@endif
