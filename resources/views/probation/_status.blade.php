@switch($probation->status())
    @case('passed') <span class="pill pill-pass">Passed {{ $probation->closed_on->format('j M Y') }}</span> @break
    @case('failed') <span class="pill pill-fail">Not passed {{ $probation->closed_on->format('j M Y') }}</span> @break
    @case('overdue') <span class="due-badge is-overdue">End review overdue since {{ $probation->ends_on->format('j M Y') }}</span> @break
    @case('final_due') <span class="due-badge">End review by {{ $probation->ends_on->format('j M Y') }}</span> @break
    @case('midpoint_due') <span class="due-badge">Midpoint review due since {{ $probation->midpoint_on->format('j M Y') }}</span> @break
    @default <span class="muted">On track, ends {{ $probation->ends_on->format('j M Y') }}</span>
@endswitch
