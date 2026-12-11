@switch($assessment->reviewStatus())
    @case('overdue') <span class="due-badge is-overdue">Review overdue since {{ $assessment->reviewDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Review by {{ $assessment->reviewDueOn()->format('j M Y') }}</span> @break
    @default <span class="muted">Review by {{ $assessment->reviewDueOn()->format('j M Y') }}</span>
@endswitch
