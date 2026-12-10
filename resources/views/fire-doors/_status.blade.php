@switch($door->status())
    @case('failed') <span class="pill pill-fail">Failed inspection {{ $door->lastInspection->inspected_on->format('j M') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not inspected yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Inspection overdue since {{ $door->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Inspect by {{ $door->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $door->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $door->nextDueOn()->format('j M Y') }}</span>
@endswitch
