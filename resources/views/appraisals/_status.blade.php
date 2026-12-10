@php($dueOn = \App\Models\OneToOne::appraisalDueOn($person))
@switch(\App\Models\OneToOne::appraisalStatus($person))
    @case('overdue') <span class="due-badge is-overdue">Appraisal overdue since {{ $dueOn->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Appraisal due {{ $dueOn->format('j M Y') }}</span> @break
    @case('ok') <span class="muted">Appraisal due {{ $dueOn->format('j M Y') }}</span> @break
    @default <span class="muted">No start date or appraisal on file</span>
@endswitch
