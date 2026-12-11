@switch($system->status())
    @case('failed') <span class="pill pill-fail">Failed · not protecting people</span> @break
    @case('never') <span class="due-badge is-overdue">Not examined yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Exam overdue since {{ $system->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Exam by {{ $system->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $system->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $system->nextDueOn()->format('j M Y') }}</span>
@endswitch
