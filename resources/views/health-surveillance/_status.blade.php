@php($check = $enrolment->lastCheck())
@switch($enrolment->status())
    @case('never') <span class="due-badge is-overdue">No check yet</span> @break
    @case('refer') <span class="due-badge is-overdue">Referred {{ $check->checked_on->format('j M Y') }}</span> @break
    @case('overdue') <span class="due-badge is-overdue">Overdue since {{ $check->next_due_on->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Due {{ $check->next_due_on->format('j M Y') }}</span> @break
    @default <span class="muted">Next {{ $check->next_due_on->format('j M Y') }}</span>
@endswitch
