@switch($system->status())
    @case('unsafe') <span class="pill pill-fail">Do not use</span> @break
    @case('repairs') <span class="due-badge is-overdue">Repairs overdue since {{ $system->lastExamination->repairs_by->format('j M Y') }}</span> @break
    @case('no_scheme') <span class="due-badge is-overdue">No written scheme</span> @break
    @case('never') <span class="due-badge is-overdue">Not examined yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Exam overdue since {{ $system->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Exam by {{ $system->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $system->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $system->nextDueOn()->format('j M Y') }}</span>
@endswitch
@if (in_array($system->status(), ['ok', 'due', 'overdue', 'no_scheme'], true) && $system->lastExamination?->repairsOutstanding()) <span class="due-badge">Repairs by {{ $system->lastExamination->repairs_by->format('j M Y') }}</span> @endif
