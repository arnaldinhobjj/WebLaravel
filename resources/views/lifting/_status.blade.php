@switch($item->status())
    @case('unsafe') <span class="pill pill-fail">Not safe to use</span> @break
    @case('never') <span class="due-badge is-overdue">Not examined yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Exam overdue since {{ $item->nextDueOn()->format('j M Y') }}</span> @break
    @case('repair_overdue') <span class="pill pill-fail">Repairs overdue since {{ $item->lastExamination->fix_by->format('j M Y') }}</span> @break
    @case('defects') <span class="pill status-waiting">Defects to fix by {{ $item->lastExamination->fix_by?->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Exam by {{ $item->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $item->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $item->nextDueOn()->format('j M Y') }}</span>
@endswitch
