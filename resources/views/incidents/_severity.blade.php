{{-- An incident's severity as a coloured pill. --}}
<span @class(['pill', 'severity-pill', 'severity-'.$incident->severity])>{{ $incident->severityLabel() }}</span>
