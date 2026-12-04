{{-- A person's latest completion of a course, as a coloured state. --}}
@if ($record === null)
    <span class="muted">—</span>
@else
    @php $state = $record->state(); @endphp
    <span @class(['pill', 'training-pill', 'pill-pass' => $state === 'valid', 'status-in_progress' => $state === 'expiring', 'pill-fail' => $state === 'expired'])
          title="Completed {{ $record->completed_on->format('j M Y') }}{{ $record->note ? ' · '.$record->note : '' }}">
        @if ($record->expires_on === null)
            Done {{ $record->completed_on->format('M Y') }}
        @elseif ($state === 'expired')
            Expired {{ $record->expires_on->format('j M Y') }}
        @else
            {{ $state === 'expiring' ? 'Runs out' : 'Until' }} {{ $record->expires_on->format('j M Y') }}
        @endif
    </span>
@endif
