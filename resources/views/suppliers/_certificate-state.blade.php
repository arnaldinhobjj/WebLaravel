@switch($certificate->state())
    @case('expired')
        <span class="pill pill-fail">Expired {{ $certificate->expires_on->format('j M Y') }}</span>
        @break
    @case('expiring')
        <span class="pill status-waiting">Runs out {{ $certificate->expires_on->format('j M Y') }}</span>
        @break
    @default
        <span class="muted small">Until {{ $certificate->expires_on->format('j M Y') }}</span>
@endswitch
