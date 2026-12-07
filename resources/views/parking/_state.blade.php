@switch($permit->state())
    @case('revoked')
        <span class="pill status-closed" title="{{ $permit->revoke_reason }}">Revoked {{ $permit->revoked_at->format('j M Y') }}</span>
        @break
    @case('expired')
        <span class="pill pill-fail">Expired {{ $permit->valid_until->format('j M Y') }}</span>
        @break
    @case('upcoming')
        <span class="pill status-waiting">From {{ $permit->valid_from->format('j M Y') }}</span>
        @break
    @default
        <span class="pill status-resolved">Valid</span>
@endswitch
