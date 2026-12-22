@extends('layouts.app')

@section('title', 'Custom fields')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Custom fields</h2>
            <p class="page-sub">Extra fields for things Fort Vale doesn’t ask about yet, such as a warranty provider on equipment or a fuel card number on a vehicle. They appear under “More details” on that kind of record’s form and page, in its exports, and its list’s search finds them. Tick “Show in the list” to give a field its own column on the list too.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('custom-fields.store') }}" class="card narrow-form custom-field-form">
        @csrf
        <h3 class="sub-title">Add a field</h3>
        <div class="field-row field-row-2">
            <label class="field">
                <span>Add to</span>
                <select name="area" required>
                    @foreach (\App\Support\CustomFields::AREAS as $area => $details)
                        <option value="{{ $area }}" @selected(old('area') === $area)>{{ $details['label'] }}</option>
                    @endforeach
                </select>
                @error('area') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Name</span>
                <input type="text" name="label" maxlength="80" required value="{{ old('label') }}" placeholder="e.g. Warranty provider" @error('label') aria-invalid="true" @enderror>
                @error('label') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Kind of answer</span>
                <select name="type" required>
                    @foreach (\App\Models\CustomField::TYPES as $type => $label)
                        <option value="{{ $type }}" @selected(old('type', 'text') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field" data-show-for="type:choice">
                <span>Choices, one per line</span>
                <textarea name="options" rows="3" maxlength="2000" @error('options') aria-invalid="true" @enderror>{{ old('options') }}</textarea>
                @error('options') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <label class="check"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" @checked(old('is_required'))> Must be filled in</label>
        <label class="check"><input type="hidden" name="show_in_list" value="0"><input type="checkbox" name="show_in_list" value="1" @checked(old('show_in_list'))> Show in the list</label>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Add field</button></div>
    </form>

    @foreach (\App\Support\CustomFields::AREAS as $area => $details)
        <section class="custom-field-area" aria-labelledby="area-{{ $area }}">
            <h3 id="area-{{ $area }}" class="sub-title">{{ $details['label'] }}</h3>
            @php($fields = $fieldsByArea->get($area, collect()))
            @if ($fields->isEmpty())
                <p class="muted small">No custom fields.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Field</th><th>Kind</th><th>Filled in on</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($fields as $field)
                                <tr id="custom-field-{{ $field->id }}">
                                    <td>
                                        <form method="POST" action="{{ route('custom-fields.update', $field) }}" class="custom-field-edit">
                                            @csrf @method('PUT')
                                            <label class="sr-only" for="label-{{ $field->id }}">Name</label>
                                            <input id="label-{{ $field->id }}" type="text" name="label" maxlength="80" required value="{{ $field->label }}">
                                            @if ($field->type === 'choice')
                                                <label class="sr-only" for="options-{{ $field->id }}">Choices, one per line</label>
                                                <textarea id="options-{{ $field->id }}" name="options" rows="2" maxlength="2000" required>{{ $field->options }}</textarea>
                                            @endif
                                            <label class="check"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" @checked($field->is_required)> Must be filled in</label>
                                            <label class="check"><input type="hidden" name="show_in_list" value="0"><input type="checkbox" name="show_in_list" value="1" @checked($field->show_in_list)> Show in the list</label>
                                            <button type="submit" class="btn btn-sm">Save</button>
                                        </form>
                                    </td>
                                    <td>{{ \App\Models\CustomField::TYPES[$field->type] ?? $field->type }}</td>
                                    <td class="nowrap">{{ $field->values_count }} {{ Str::plural('record', $field->values_count) }}</td>
                                    <td class="row-actions">
                                        @unless ($loop->first)
                                            <form method="POST" action="{{ route('custom-fields.move', $field) }}">@csrf<input type="hidden" name="direction" value="up"><button type="submit" class="tool-btn" title="Move up"><x-icon name="chevron-left" :size="16" class="rotate-90" /><span class="sr-only">Move “{{ $field->label }}” up</span></button></form>
                                        @endunless
                                        @unless ($loop->last)
                                            <form method="POST" action="{{ route('custom-fields.move', $field) }}">@csrf<input type="hidden" name="direction" value="down"><button type="submit" class="tool-btn" title="Move down"><x-icon name="chevron-right" :size="16" class="rotate-90" /><span class="sr-only">Move “{{ $field->label }}” down</span></button></form>
                                        @endunless
                                        <form method="POST" action="{{ route('custom-fields.destroy', $field) }}" data-confirm="Remove “{{ $field->label }}”? What was filled in for it on {{ $field->values_count }} {{ Str::plural('record', $field->values_count) }} goes too.">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="link-btn danger small">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach
@endsection
