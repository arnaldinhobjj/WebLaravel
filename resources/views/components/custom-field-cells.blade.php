@props(['columns', 'record'])
{{-- This record's custom fields shown in the list, one cell each. --}}
@foreach ($columns->fields as $field)
    @php($value = $columns->value($record, $field))
    <td>{{ $value === '' ? '—' : $value }}</td>
@endforeach
