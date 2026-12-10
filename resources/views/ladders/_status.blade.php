@switch($ladder->status())
    @case('failed') <span class="pill pill-fail">Do not use · failed {{ $ladder->lastInspection->inspected_on->format('j M') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not inspected yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Inspection overdue since {{ $ladder->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Inspect by {{ $ladder->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $ladder->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $ladder->nextDueOn()->format('j M Y') }}</span>
@endswitch
