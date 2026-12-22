@props(['columns', 'record'])
{{-- This record's custom fields shown in the list, one cell each. --}}
@foreach ($columns->fields as $field)
    @php($value = $columns->listValue($record, $field))
    <td class="custom-field-cell">{{ $value === '' ? '—' : $value }}</td>
@endforeach
