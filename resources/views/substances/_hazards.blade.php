@foreach ($substance->hazardLabels() as $label)
    <span class="pill pill-hazard">{{ $label }}</span>
@endforeach
