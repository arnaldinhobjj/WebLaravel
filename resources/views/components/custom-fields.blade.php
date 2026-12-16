@props(['area', 'record' => null])
{{-- Fields an admin added to this kind of record (Settings → Custom fields). --}}
@php($customFields = \App\Support\CustomFields::forForm($area, $record))
@if ($customFields !== [])
    <fieldset class="card custom-fields">
        <legend class="sub-title">More details</legend>
        <div class="field-row field-row-2">
            @foreach ($customFields as ['field' => $field, 'value' => $value])
                @php($name = "custom[{$field->id}]")
                @php($errorKey = "custom.{$field->id}")
                @if ($field->type === 'yes_no')
                    <div class="field">
                        <input type="hidden" name="{{ $name }}" value="0">
                        <label class="check"><input type="checkbox" name="{{ $name }}" value="1" @checked($value === '1')> {{ $field->label }}</label>
                        @error($errorKey) <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @else
                    <label class="field">
                        <span>{{ $field->label }} @unless ($field->is_required)<small>(optional)</small>@endunless</span>
                        @if ($field->type === 'choice')
                            <select name="{{ $name }}" @required($field->is_required) @error($errorKey) aria-invalid="true" @enderror>
                                <option value="">—</option>
                                @foreach ($field->choices() as $choice)
                                    <option value="{{ $choice }}" @selected($value === $choice)>{{ $choice }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="{{ ['number' => 'number', 'date' => 'date'][$field->type] ?? 'text' }}" name="{{ $name }}" value="{{ $value }}" @if ($field->type === 'number') step="any" @elseif ($field->type === 'text') maxlength="500" @endif @required($field->is_required) @error($errorKey) aria-invalid="true" @enderror>
                        @endif
                        @error($errorKey) <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                @endif
            @endforeach
        </div>
    </fieldset>
@endif
