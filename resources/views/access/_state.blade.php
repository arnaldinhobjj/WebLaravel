{{-- Whether a badge or key is in use, running out, expired, returned or lost. --}}
@php $state = $credential->state(); @endphp
<span @class(['pill', 'training-pill', 'pill-pass' => $state === 'active' && $credential->expires_on !== null, 'status-in_progress' => $state === 'expiring', 'pill-fail' => $state === 'expired' || $state === 'lost', 'status-closed' => $state === 'returned'])>
    @switch($state)
        @case('returned') Returned {{ $credential->returned_on->format('j M Y') }} @break
        @case('lost') Lost {{ $credential->lost_on->format('j M Y') }} @break
        @case('expired') Expired {{ $credential->expires_on->format('j M Y') }} @break
        @case('expiring') Runs out {{ $credential->expires_on->format('j M Y') }} @break
        @default {{ $credential->expires_on ? 'Until '.$credential->expires_on->format('j M Y') : 'No expiry' }}
    @endswitch
</span>
