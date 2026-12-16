{{-- Where a visitor is: expected, late, on site, still signed in from an earlier day, or gone. --}}
@if ($visitor->isOverstaying())
    <span class="pill pill-fail" title="Probably forgot to sign out">Still signed in since {{ $visitor->arrived_at->format('j M, H:i') }}</span>
@elseif ($visitor->isOnSite())
    <span class="pill status-resolved"><span class="pill-dot"></span> On site since {{ $visitor->arrived_at->format('H:i') }}</span>
@elseif ($visitor->hasLeft())
    <span class="pill status-closed">Left {{ $visitor->left_at->isToday() ? $visitor->left_at->format('H:i') : $visitor->left_at->format('j M, H:i') }}</span>
@elseif ($visitor->isLate())
    <span class="pill status-in_progress">Late · expected {{ $visitor->expected_at->isToday() ? $visitor->expected_at->format('H:i') : $visitor->expected_at->format('j M, H:i') }}</span>
@elseif ($visitor->expected_at)
    <span class="pill status-open">Expected {{ $visitor->expected_at->isToday() ? $visitor->expected_at->format('H:i') : $visitor->expected_at->format('j M, H:i') }}</span>
@else
    <span class="pill status-open">Expected</span>
@endif
@if ($visitor->agreed_at)
    <br><span class="muted small" title="Agreed {{ $visitor->agreed_at->format('j M Y, H:i') }}">Agreed to rules v{{ $visitor->agreement_version }}</span>
@endif
