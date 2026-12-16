@props(['url', 'label' => 'Export'])
{{-- The same download links on every list: CSV, Excel and PDF of the same export. --}}
@php
    $withFormat = fn (string $format): string => $format === 'csv' ? $url : $url.(str_contains($url, '?') ? '&' : '?').'format='.$format;
@endphp
<span {{ $attributes->merge(['class' => 'export-links']) }} role="group" aria-label="{{ $label }}">
    <span class="export-links-label"><x-icon name="download" :size="16" /> {{ $label }}</span>
    @foreach (\App\Http\Middleware\ConvertCsvExport::FORMATS as $format => $name)
        <a href="{{ $withFormat($format) }}" class="btn btn-sm" title="Download as {{ $name }}">{{ $name }}</a>
    @endforeach
</span>
