@props(['columns'])
{{-- Table heads for the custom fields shown in this list (see CustomFieldColumns). --}}
@foreach ($columns->fields as $field)
    <th>{{ $field->label }}</th>
@endforeach
